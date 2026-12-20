<?php

namespace MPG;

class BackupController extends Controller {

    private const EXPORT_BINARY = 'mongodump';

    private const IMPORT_BINARY = 'mongorestore';

    public function manage() : ViewResponse {

        AuthController::ensureUserIsLogged();

        return $this->renderBackupView();

    }

    /**
     * Exports the selected database, or some of its collections, to a gzipped
     * mongodump archive and sends it to the browser.
     */
    public function export() : ViewResponse|FileResponse {

        AuthController::ensureUserIsLogged();

        if ( !self::isToolAvailable(self::EXPORT_BINARY) ) {
            return $this->renderBackupView(
                '', 'Export is unavailable: mongodump was not found on the server.'
            );
        }

        $archivePath = null;

        try {

            $databaseName = self::validateDatabaseName($_POST['database_name'] ?? '');

            $collectionNames = self::listCollectionNames($databaseName);

            if ( empty($collectionNames) ) {
                throw new \Exception(
                    'Database "' . $databaseName . '" has no collection to export.'
                );
            }

            $archivePath = tempnam(sys_get_temp_dir(), 'mpg-mongodump-');

            if ( $archivePath === false ) {
                throw new \Exception('Impossible to create a temporary file.');
            }

            $commandArguments = [
                self::EXPORT_BINARY,
                '--uri=' . MongoDBHelper::getConnectionUri(),
                '--db=' . $databaseName,
                '--archive=' . $archivePath,
                '--gzip'
            ];

            $selectedCollectionNames = self::readSelectedCollectionNames($collectionNames);

            if ( !is_null($selectedCollectionNames) ) {

                foreach ( array_diff($collectionNames, $selectedCollectionNames) as $excludedCollectionName ) {
                    $commandArguments[] = '--excludeCollection=' . $excludedCollectionName;
                }

            }

            [$exitCode, $output] = self::runCommand($commandArguments);

            if ( $exitCode !== 0 ) {
                throw new \Exception('mongodump failed: ' . self::summarizeToolOutput($output));
            }

            $archiveContents = file_get_contents($archivePath);

            if ( $archiveContents === false ) {
                throw new \Exception('Impossible to read the exported archive.');
            }

        } catch (\Throwable $th) {
            return $this->renderBackupView('', $th->getMessage());
        } finally {
            if ( is_string($archivePath) && is_file($archivePath) ) {
                @unlink($archivePath);
            }
        }

        $safeDatabaseName = preg_replace('/[^A-Za-z0-9._-]/', '_', $databaseName);
        $archiveFilename = 'mongodump-' . $safeDatabaseName . '-' . date('Ymd-His') . '.archive.gz';

        return new FileResponse(200, $archiveContents, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="' . $archiveFilename . '"',
            'Content-Length' => (string) strlen($archiveContents)
        ]);

    }

    /**
     * Describes what an archive upload would restore, before the import runs.
     * Used by the "Check archive" button.
     */
    public function analyze() : JsonResponse {

        if ( !self::isToolAvailable(self::IMPORT_BINARY) ) {
            return new JsonResponse(200, [
                'error' => 'Import is unavailable: mongorestore was not found on the server.'
            ]);
        }

        try {

            [$databaseName, $renameDatabase, $sourceDatabaseName, $archivePath]
                = self::readImportRequest();

            $commandArguments = self::buildRestoreArguments(
                $archivePath, $databaseName, $renameDatabase, $sourceDatabaseName
            );

            [$exitCode, $output] = self::runCommand(
                array_merge($commandArguments, ['--dryRun', '-v'])
            );

            if ( $exitCode !== 0 ) {
                throw new \Exception('mongorestore failed: ' . self::summarizeToolOutput($output));
            }

            $namespaces = self::detectRestoredNamespaces($output);

            if ( empty($namespaces) ) {
                throw new \Exception('No collection was found in the archive.');
            }

            return new JsonResponse(
                200, self::buildRestorePlan($namespaces, $databaseName, $renameDatabase)
            );

        } catch (\Throwable $th) {
            return new JsonResponse(200, ['error' => $th->getMessage()]);
        }

    }

    /**
     * Restores an uploaded mongodump archive with mongorestore.
     */
    public function import() : ViewResponse {

        AuthController::ensureUserIsLogged();

        if ( !self::isToolAvailable(self::IMPORT_BINARY) ) {
            return $this->renderBackupView(
                '', 'Import is unavailable: mongorestore was not found on the server.'
            );
        }

        try {

            [$databaseName, $renameDatabase, $sourceDatabaseName, $archivePath]
                = self::readImportRequest();

            $commandArguments = self::buildRestoreArguments(
                $archivePath, $databaseName, $renameDatabase, $sourceDatabaseName
            );

            [$exitCode, $output] = self::runCommand($commandArguments);

            if ( $exitCode !== 0 ) {
                throw new \Exception('mongorestore failed: ' . self::summarizeToolOutput($output));
            }

            [$restoredDocumentsCount, $failedDocumentsCount] = self::extractRestoredDocumentsCounts($output);

            // mongorestore can exit with code 0 even when some documents failed to restore.
            if ( $failedDocumentsCount > 0 ) {
                throw new \Exception(
                    'mongorestore restored ' . $restoredDocumentsCount . ' document(s), but '
                    . $failedDocumentsCount . ' document(s) failed to restore: '
                    . self::extractErrorDetail($output)
                );
            }

            if ( $renameDatabase ) {
                $successMessage = $restoredDocumentsCount . ' document(s) restored into database '
                    . $databaseName . '.';
            } else {
                $successMessage = $restoredDocumentsCount
                    . ' document(s) restored into the database(s) stored in the archive.';
            }

            return $this->renderBackupView($successMessage);

        } catch (\Throwable $th) {
            return $this->renderBackupView('', $th->getMessage());
        }

    }

    private function renderBackupView(
        string $successMessage = '', string $errorMessage = ''
    ) : ViewResponse {

        return new ViewResponse(200, 'backupDatabase', [
            'databaseNames' => DatabasesController::getDatabaseNames(),
            'isExportAvailable' => self::isToolAvailable(self::EXPORT_BINARY),
            'isImportAvailable' => self::isToolAvailable(self::IMPORT_BINARY),
            'maxFileSize' => ini_get('upload_max_filesize'),
            'successMessage' => $successMessage,
            'errorMessage' => $errorMessage
        ]);

    }

    /**
     * Reads the uploaded archive and the import options from the request.
     *
     * @throws \Exception
     *
     * @return array{0: string, 1: bool, 2: string, 3: string} Database name, database
     * rename flag, source database name and uploaded file path.
     */
    private static function readImportRequest() : array {

        if ( !isset($_FILES['backup_file']) || !isset($_POST['database_name']) ) {
            throw new \Exception('Please select a database and an archive file.');
        }

        $upload = $_FILES['backup_file'];

        if ( $upload['error'] !== UPLOAD_ERR_OK ) {
            throw new \Exception(self::describeUploadError($upload['error']));
        }

        if ( !is_uploaded_file($upload['tmp_name']) ) {
            throw new \Exception('Uploaded file is invalid.');
        }

        $databaseName = self::validateDatabaseName($_POST['database_name']);

        $renameDatabase = isset($_POST['rename_database'])
            && $_POST['rename_database'] === '1';

        $sourceDatabaseName = trim((string) ($_POST['source_database_name'] ?? ''));

        if ( $sourceDatabaseName !== '' ) {
            $sourceDatabaseName = self::validateDatabaseName(
                $sourceDatabaseName,
                'Source database name contains unsupported characters.'
            );
        }

        return [$databaseName, $renameDatabase, $sourceDatabaseName, $upload['tmp_name']];

    }

    /**
     * Builds the mongorestore arguments for an archive.
     *
     * @throws \Exception
     *
     * @return string[]
     */
    private static function buildRestoreArguments(
        string $archivePath, string $databaseName, bool $renameDatabase, string $sourceDatabaseName
    ) : array {

        $commandArguments = [
            self::IMPORT_BINARY,
            '--uri=' . MongoDBHelper::getConnectionUri(),
            '--archive=' . $archivePath
        ];

        if ( self::isGzipFile($archivePath) ) {
            $commandArguments[] = '--gzip';
        }

        if ( !$renameDatabase ) {
            return $commandArguments;
        }

        if ( $sourceDatabaseName === '' ) {

            $sourceDatabaseNames = self::detectSourceDatabaseNames($commandArguments);

            if ( count($sourceDatabaseNames) === 0 ) {
                throw new \Exception('No collection was found in the archive.');
            }

            if ( count($sourceDatabaseNames) > 1 ) {
                throw new \Exception(
                    'The archive contains several databases (' . implode(', ', $sourceDatabaseNames)
                    . '). Enter the source database name to restore into "' . $databaseName . '".'
                );
            }

            $sourceDatabaseName = $sourceDatabaseNames[0];

        }

        $commandArguments[] = '--nsFrom=' . $sourceDatabaseName . '.*';
        $commandArguments[] = '--nsTo=' . $databaseName . '.*';

        return $commandArguments;

    }

    /**
     * Lists the collections of a database.
     *
     * @return string[]
     */
    private static function listCollectionNames(string $databaseName) : array {

        $database = MongoDBHelper::getClient()->selectDatabase($databaseName);

        $collectionNames = [];

        foreach ( $database->listCollections() as $collectionInfo ) {
            $collectionNames[] = $collectionInfo['name'];
        }

        sort($collectionNames);

        return $collectionNames;

    }

    /**
     * Returns the collection names selected in the export form, or null when
     * the form does not select collections (all collections are exported).
     *
     * @param string[] $availableCollectionNames
     *
     * @throws \Exception
     *
     * @return string[]|null
     */
    private static function readSelectedCollectionNames(
        array $availableCollectionNames
    ) : ?array {

        if ( !isset($_POST['collections']) || !is_array($_POST['collections']) ) {
            return null;
        }

        $requestedCollectionNames = [];

        foreach ( $_POST['collections'] as $collectionName ) {
            if ( is_string($collectionName) ) {
                $requestedCollectionNames[] = $collectionName;
            }
        }

        $selectedCollectionNames = array_values(
            array_intersect($requestedCollectionNames, $availableCollectionNames)
        );

        if ( empty($selectedCollectionNames) ) {
            throw new \Exception('Please select at least one collection to export.');
        }

        return $selectedCollectionNames;

    }

    /**
     * Checks that a MongoDB Database Tools binary is installed on the server.
     */
    private static function isToolAvailable(string $binaryName) : bool {

        $lookupCommand = (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') ? 'where' : 'command -v';

        $lookupResult = shell_exec($lookupCommand . ' ' . escapeshellarg($binaryName) . ' 2>&1');

        return is_string($lookupResult) && trim($lookupResult) !== '';

    }

    /**
     * Runs a command without a shell injection risk and returns its exit code and output.
     *
     * @param string[] $arguments Binary name followed by its arguments.
     *
     * @return array{0: int, 1: string}
     */
    private static function runCommand(array $arguments) : array {

        $command = implode(' ', array_map('escapeshellarg', $arguments)) . ' 2>&1';

        $outputLines = [];
        $exitCode = 0;

        exec($command, $outputLines, $exitCode);

        return [$exitCode, implode("\n", $outputLines)];

    }

    /**
     * Lists database names found in an archive by doing a dry run of mongorestore.
     *
     * @param string[] $commandArguments mongorestore arguments without namespace options.
     *
     * @return string[]
     */
    private static function detectSourceDatabaseNames(array $commandArguments) : array {

        [$exitCode, $output] = self::runCommand(
            array_merge($commandArguments, ['--dryRun', '-v'])
        );

        if ( $exitCode !== 0 ) {
            throw new \Exception('mongorestore failed: ' . self::summarizeToolOutput($output));
        }

        $sourceDatabaseNames = [];

        foreach ( self::detectRestoredNamespaces($output) as $namespace ) {
            $sourceDatabaseNames[] = explode('.', $namespace['source'], 2)[0];
        }

        $sourceDatabaseNames = array_values(array_unique($sourceDatabaseNames));
        sort($sourceDatabaseNames);

        return $sourceDatabaseNames;

    }

    /**
     * Reads the collections that mongorestore would restore, from a dry run output.
     * Each item keeps the source and the target namespace.
     *
     * @return array<int, array{source: string, target: string}>
     */
    private static function detectRestoredNamespaces(string $output) : array {

        $namespaces = [];

        if ( preg_match_all(
            '/found collection (\S+) (?:bson|metadata) to restore to (\S+)/',
            $output, $matches
        ) ) {

            foreach ( $matches[1] as $index => $sourceNamespace ) {

                $targetNamespace = $matches[2][$index];

                // A collection name can contain dots: always split on the first one.
                $namespaces[$targetNamespace] = [
                    'source' => $sourceNamespace,
                    'target' => $targetNamespace
                ];

            }

        }

        ksort($namespaces);

        return array_values($namespaces);

    }

    /**
     * Builds a readable restore plan: which collection is restored where, and
     * whether the target collection already exists.
     *
     * @param array<int, array{source: string, target: string}> $namespaces
     *
     * @return array
     */
    private static function buildRestorePlan(
        array $namespaces, string $databaseName, bool $renameDatabase
    ) : array {

        $client = MongoDBHelper::getClient();

        $existingCollectionNames = [];
        $sourceDatabaseNames = [];
        $targetDatabaseNames = [];

        $collections = [];
        $existingCollectionsCount = 0;
        $newCollectionsCount = 0;

        foreach ( $namespaces as $namespace ) {

            $sourceParts = explode('.', $namespace['source'], 2);
            $targetParts = explode('.', $namespace['target'], 2);

            $sourceDatabaseName = $sourceParts[0];
            $targetDatabaseName = $targetParts[0];
            $targetCollectionName = $targetParts[1] ?? $namespace['target'];

            $sourceDatabaseNames[] = $sourceDatabaseName;
            $targetDatabaseNames[] = $targetDatabaseName;

            if ( !isset($existingCollectionNames[$targetDatabaseName]) ) {
                $existingCollectionNames[$targetDatabaseName] = [];
                $targetDatabase = $client->selectDatabase($targetDatabaseName);
                foreach ( $targetDatabase->listCollections() as $collectionInfo ) {
                    $existingCollectionNames[$targetDatabaseName][$collectionInfo['name']] = true;
                }
            }

            $exists = isset($existingCollectionNames[$targetDatabaseName][$targetCollectionName]);

            $documentCount = null;

            if ( $exists ) {
                $existingCollectionsCount++;
                try {
                    $documentCount = $client->selectCollection(
                        $targetDatabaseName, $targetCollectionName
                    )->estimatedDocumentCount();
                } catch (\Throwable $th) {
                    // Views and special collections cannot be counted: keep null.
                    $documentCount = null;
                }
            } else {
                $newCollectionsCount++;
            }

            $collections[] = [
                'source' => $namespace['source'],
                'target' => $namespace['target'],
                'targetDatabase' => $targetDatabaseName,
                'targetCollection' => $targetCollectionName,
                'exists' => $exists,
                'documentCount' => $documentCount
            ];

        }

        $sourceDatabaseNames = array_values(array_unique($sourceDatabaseNames));
        $targetDatabaseNames = array_values(array_unique($targetDatabaseNames));
        sort($sourceDatabaseNames);
        sort($targetDatabaseNames);

        return [
            'renameDatabase' => $renameDatabase,
            'sourceDatabaseNames' => $sourceDatabaseNames,
            'targetDatabaseNames' => $targetDatabaseNames,
            'targetDatabaseName' => $databaseName,
            'collections' => $collections,
            'existingCollectionsCount' => $existingCollectionsCount,
            'newCollectionsCount' => $newCollectionsCount
        ];

    }

    private static function isGzipFile(string $filePath) : bool {

        $fileHandle = @fopen($filePath, 'rb');
        if ( $fileHandle === false ) {
            return false;
        }

        $magicBytes = fread($fileHandle, 2);
        fclose($fileHandle);

        return $magicBytes === "\x1f\x8b";

    }

    /**
     * @return array{0: int, 1: int} Restored then failed documents count.
     */
    private static function extractRestoredDocumentsCounts(string $output) : array {

        $restoredCount = 0;
        $failedCount = 0;

        if ( preg_match('/(\d+) document\(s\) restored successfully/', $output, $matches) ) {
            $restoredCount = intval($matches[1]);
        }

        if ( preg_match('/(\d+) document\(s\) failed to restore/', $output, $matches) ) {
            $failedCount = intval($matches[1]);
        }

        return [$restoredCount, $failedCount];

    }

    /**
     * Returns the first error line from mongodump or mongorestore output, without credentials.
     */
    private static function extractErrorDetail(string $output) : string {

        $output = self::removeCredentials($output);
        $output = preg_replace('/^\d{4}-\d{2}-\d{2}T\S+\s+/m', '', $output);

        foreach ( explode("\n", $output) as $line ) {
            if ( stripos($line, 'error') !== false || stripos($line, 'failed:') !== false ) {
                return trim($line);
            }
        }

        return self::summarizeToolOutput($output);

    }

    /**
     * Returns a short, readable error from mongodump or mongorestore output, without credentials.
     */
    private static function summarizeToolOutput(string $output) : string {

        $output = self::removeCredentials($output);
        $output = preg_replace('/^\d{4}-\d{2}-\d{2}T\S+\s+/m', '', $output);

        $lines = array_values(array_filter(
            array_map('trim', explode("\n", $output)),
            function($line) { return $line !== ''; }
        ));

        foreach ( $lines as $line ) {
            if ( stripos($line, 'failed:') !== false ) {
                return $line;
            }
        }

        return empty($lines) ? 'Unknown error.' : end($lines);

    }

    private static function removeCredentials(string $output) : string {

        $connectionUri = MongoDBHelper::getConnectionUri();

        $secrets = [
            $connectionUri,
            $_SESSION['mpg']['mongodb_password'] ?? '',
            rawurlencode($_SESSION['mpg']['mongodb_password'] ?? '')
        ];

        foreach ( $secrets as $secret ) {
            if ( $secret !== '' ) {
                $output = str_replace($secret, '***', $output);
            }
        }

        return preg_replace('#mongodb(\+srv)?://[^\s@]+@#i', 'mongodb$1://***@', $output);

    }

    private static function describeUploadError(int $uploadErrorCode) : string {

        switch ( $uploadErrorCode ) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return 'The archive file is too big. Max file size: ' . ini_get('upload_max_filesize') . '.';
            case UPLOAD_ERR_PARTIAL:
                return 'The archive file was only partially uploaded.';
            case UPLOAD_ERR_NO_FILE:
                return 'Please select an archive file on your computer.';
            default:
                return 'Impossible to upload the archive file (error code ' . $uploadErrorCode . ').';
        }

    }

    private static function validateDatabaseName(
        $databaseName, string $message = 'Please select a database.'
    ) : string {

        if ( !is_string($databaseName) || trim($databaseName) === '' ) {
            throw new \Exception($message);
        }

        $databaseName = trim($databaseName);

        // MongoDB forbids these characters in database names.
        if ( preg_match('/[\\\\\/\. "$*<>:|?\x00-\x1f]/', $databaseName) ) {
            throw new \Exception('Database name contains unsupported characters.');
        }

        return $databaseName;

    }

}
