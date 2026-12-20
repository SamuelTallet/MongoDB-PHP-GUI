<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>MongoDB PHP GUI v<?php echo MPG\VERSION; ?></title>

    <link rel="icon" href="./assets/images/mpg-icon.svg">
    <link rel="mask-icon" href="./assets/images/mpg-safari-icon.svg" color="#6eb825">
    <link rel="apple-touch-icon" href="./assets/images/mpg-ios-icon.png">

    <link rel="stylesheet" href="./assets/css/ubuntu-font.css">
    <link rel="stylesheet" href="./assets/css/fontawesome-custom.css">
    <link rel="stylesheet" href="./assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="./source/css/inner.css">

    <script src="./source/js/_base.js"></script>
    <script src="./source/js/backupDatabase.js"></script>

</head>

<body>

    <?php require MPG\ABS_PATH . '/views/parts/menu.view.php'; ?>

    <div class="container-fluid">

        <div class="row">

            <div class="col-md-3">

                <div class="row">

                    <div class="col-md-12">

                        <?php require MPG\ABS_PATH . '/views/parts/databases.view.php'; ?>

                    </div>
                    
                </div>
                
            </div>
            
            <div class="col-md-9">

                <div class="row">

                    <div class="col-md-12">
                        
                        <?php
                        if ( !empty($successMessage) ) :
                        ?>
                            <h2>Result</h2>
                            <div class="alert alert-success" role="alert">Success: <?php echo htmlspecialchars($successMessage); ?></div>
                        <?php
                        endif;
                        ?>

                        <?php
                        if ( !empty($errorMessage) ) :
                        ?>
                            <h2>Result</h2>
                            <div class="alert alert-danger" role="alert">Error: <?php echo htmlspecialchars($errorMessage); ?></div>
                        <?php
                        endif;
                        ?>

                        <?php
                        if ( !$isExportAvailable && !$isImportAvailable ) :
                        ?>
                            <div class="alert alert-info" role="alert">
                                Full database export and import are unavailable: the MongoDB Database Tools
                                binaries (mongodump and mongorestore) were not found on the server.
                                Install MongoDB Database Tools to enable this feature.
                            </div>
                        <?php
                        endif;
                        ?>

                        <h2>Export database</h2>

                        <?php
                        if ( $isExportAvailable ) :
                        ?>
                            <p>
                                Export the selected database to a gzipped mongodump archive.
                                Select a database in the list first, then choose the collections to export.
                            </p>

                            <form id="mpg-export-database-form" method="POST" action="./exportDatabase">

                                <input type="hidden" name="database_name" value="">

                                <div class="form-group">

                                    <label>Collections to export</label>

                                    <p id="mpg-export-collections-hint">
                                        Select a database in the list to see its collections.
                                    </p>

                                    <div id="mpg-export-collections" class="d-none">

                                        <div class="form-check">

                                            <input id="mpg-export-select-all" type="checkbox"
                                                class="form-check-input" checked>

                                            <label class="form-check-label" for="mpg-export-select-all">
                                                <strong>All collections</strong>
                                            </label>

                                        </div>

                                        <div id="mpg-export-collections-list"></div>

                                    </div>

                                </div>

                                <button id="mpg-export-database-button" type="submit" class="btn btn-primary">
                                    Export database
                                </button>

                            </form>
                        <?php
                        else :
                        ?>
                            <div class="alert alert-info" role="alert">
                                Export is unavailable: mongodump was not found on the server.
                            </div>
                        <?php
                        endif;
                        ?>

                        <h2>Import database</h2>

                        <?php
                        if ( $isImportAvailable ) :
                        ?>
                            <p>
                                Restore the selected database from a mongodump archive (.archive or .archive.gz).
                                Select a database in the list first. By default, the archive is restored into the
                                selected database. Max upload size: <?php echo htmlspecialchars($maxFileSize); ?>.
                            </p>

                            <form id="mpg-import-database-form" method="POST" action="./importBackup" enctype="multipart/form-data">

                                <input type="hidden" name="database_name" value="">

                                <div class="form-group">

                                    <input id="mpg-import-database-file" type="file" name="backup_file"
                                        class="form-control-file d-inline align-middle">

                                </div>

                                <div class="form-group">

                                    <div class="form-check">

                                        <input id="mpg-rename-database-checkbox" type="checkbox" name="rename_database"
                                            value="1" class="form-check-input" checked>

                                        <label class="form-check-label" for="mpg-rename-database-checkbox">
                                            Restore into the selected database (rename the database stored in the archive)
                                        </label>

                                    </div>

                                    <label for="mpg-source-database-input">
                                        Source database name in the archive (optional, detected automatically)
                                    </label>

                                    <input id="mpg-source-database-input" type="text" name="source_database_name"
                                        class="form-control" placeholder="Detected automatically">

                                </div>

                                <button id="mpg-import-database-check-button" type="button" class="btn btn-secondary">
                                    Check archive
                                </button>

                                <button id="mpg-import-database-button" type="submit" class="btn btn-primary" disabled>
                                    Import database
                                </button>

                            </form>

                            <div id="mpg-import-preview" class="alert alert-warning d-none" role="alert">

                                <h4 class="alert-heading">Restore summary</h4>

                                <p id="mpg-import-preview-target"></p>

                                <ul id="mpg-import-preview-collections"></ul>

                                <p>
                                    No collection is dropped and no existing document is deleted.
                                    The restore only adds documents. A document that has the same
                                    <code>_id</code> as an existing one is not replaced:
                                    mongorestore reports an error for it.
                                </p>

                                <p class="mb-0">
                                    Click "Import database" to run the restore.
                                </p>

                            </div>

                            <div id="mpg-import-error" class="alert alert-danger d-none" role="alert"></div>
                        <?php
                        else :
                        ?>
                            <div class="alert alert-info" role="alert">
                                Import is unavailable: mongorestore was not found on the server.
                            </div>
                        <?php
                        endif;
                        ?>

                    </div>

                </div>
                
            </div>
            
        </div>
        
    </div>

</body>

</html>
