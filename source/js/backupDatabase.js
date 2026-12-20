/**
 * Resets the import check: hides the restore summary and disables the import button.
 *
 * @returns {void}
 */
MPG.helpers.resetImportDatabaseCheck = function() {

    var preview = document.querySelector('#mpg-import-preview');
    var errorPanel = document.querySelector('#mpg-import-error');
    var importButton = document.querySelector('#mpg-import-database-button');

    if ( preview ) {
        preview.classList.add('d-none');
    }

    if ( errorPanel ) {
        errorPanel.classList.add('d-none');
        errorPanel.textContent = '';
    }

    if ( importButton ) {
        importButton.disabled = true;
    }

};

/**
 * Fills the database name of a form with the selected database.
 *
 * @param {string} formSelector
 *
 * @returns {boolean} False when no database is selected.
 */
MPG.helpers.fillSelectedDatabase = function(formSelector) {

    if ( MPG.databaseName === '' ) {
        window.alert('Please select a database.');
        return false;
    }

    document.querySelector(formSelector + ' input[name="database_name"]').value = MPG.databaseName;

    return true;

};

/**
 * Loads the collections of the selected database into the export form.
 *
 * @param {string} databaseName
 *
 * @returns {void}
 */
MPG.helpers.loadExportDatabaseCollections = function(databaseName) {

    var hint = document.querySelector('#mpg-export-collections-hint');
    var container = document.querySelector('#mpg-export-collections');
    var list = document.querySelector('#mpg-export-collections-list');

    MPG.helpers.resetImportDatabaseCheck();

    if ( !hint || !container || !list ) {
        return;
    }

    hint.classList.remove('d-none');
    hint.textContent = 'Loading collections...';
    container.classList.add('d-none');
    list.innerHTML = '';

    MPG.helpers.doAjaxRequest(
        'POST', './listCollections', function(response) {

            var collectionNames = JSON.parse(response);

            if ( collectionNames.length === 0 ) {
                hint.textContent = 'No collection found in this database.';
                return;
            }

            hint.classList.add('d-none');
            container.classList.remove('d-none');

            collectionNames.forEach(function(collectionName, index) {

                var checkboxId = 'mpg-export-collection-checkbox-' + index;

                var wrapper = document.createElement('div');
                wrapper.className = 'form-check';

                var checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.className = 'form-check-input mpg-export-collection-checkbox';
                checkbox.name = 'collections[]';
                checkbox.id = checkboxId;
                checkbox.value = collectionName;
                checkbox.checked = true;

                var label = document.createElement('label');
                label.className = 'form-check-label';
                label.htmlFor = checkboxId;
                label.textContent = collectionName;

                wrapper.appendChild(checkbox);
                wrapper.appendChild(label);
                list.appendChild(wrapper);

            });

            document.querySelector('#mpg-export-select-all').checked = true;

        },
        JSON.stringify({ 'databaseName': databaseName })
    );

};

/**
 * Adds an event listener on the "All collections" checkbox.
 *
 * @returns {void}
 */
MPG.eventListeners.addExportSelectAll = function() {

    var selectAllCheckbox = document.querySelector('#mpg-export-select-all');

    if ( !selectAllCheckbox ) {
        return;
    }

    selectAllCheckbox.addEventListener('change', function(_event) {

        document.querySelectorAll('.mpg-export-collection-checkbox').forEach(
            function(collectionCheckbox) {
                collectionCheckbox.checked = selectAllCheckbox.checked;
            }
        );

    });

};

/**
 * Adds an event listener on "Export database" button.
 * 
 * @returns {void}
 */
MPG.eventListeners.addExportDatabase = function() {

    var exportButton = document.querySelector('#mpg-export-database-button');

    if ( !exportButton ) {
        return;
    }

    exportButton.addEventListener('click', function(event) {

        event.preventDefault();

        if ( !MPG.helpers.fillSelectedDatabase('#mpg-export-database-form') ) {
            return;
        }

        if ( document.querySelectorAll('.mpg-export-collection-checkbox:checked').length === 0 ) {
            return window.alert('Please select at least one collection to export.');
        }

        document.querySelector('#mpg-export-database-form').submit();

    });

};

/**
 * Shows the restore summary returned by the server.
 *
 * @param {object} plan
 *
 * @returns {void}
 */
MPG.helpers.showImportPlan = function(plan) {

    var preview = document.querySelector('#mpg-import-preview');
    var targetText = document.querySelector('#mpg-import-preview-target');
    var collectionsList = document.querySelector('#mpg-import-preview-collections');
    var importButton = document.querySelector('#mpg-import-database-button');

    if ( plan.renameDatabase ) {
        targetText.textContent = 'The archive will be restored into database: '
            + plan.targetDatabaseNames.join(', ') + '.';
    } else {
        targetText.textContent = 'The archive will be restored into the database(s) '
            + 'stored in the archive: ' + plan.targetDatabaseNames.join(', ') + '.';
    }

    collectionsList.innerHTML = '';

    plan.collections.forEach(function(collection) {

        var item = document.createElement('li');
        var description = collection.target;

        if ( collection.exists ) {

            description += ' - this collection exists';

            if ( collection.documentCount !== null ) {
                description += ' (about ' + collection.documentCount + ' document(s))';
            }

            description += ': documents will be added to it.';

        } else {
            description += ' - this collection does not exist: it will be created.';
        }

        item.textContent = description;
        collectionsList.appendChild(item);

    });

    if ( importButton ) {
        importButton.disabled = false;
    }

    preview.classList.remove('d-none');

};

/**
 * Shows an error for the archive check.
 *
 * @param {string} message
 *
 * @returns {void}
 */
MPG.helpers.showImportCheckError = function(message) {

    var errorPanel = document.querySelector('#mpg-import-error');

    if ( !errorPanel ) {
        return;
    }

    errorPanel.textContent = 'Error: ' + message;
    errorPanel.classList.remove('d-none');

};

/**
 * Adds an event listener on "Check archive" button.
 * The restore only runs after the user sees the summary.
 *
 * @returns {void}
 */
MPG.eventListeners.addCheckImportDatabase = function() {

    var checkButton = document.querySelector('#mpg-import-database-check-button');
    var importForm = document.querySelector('#mpg-import-database-form');
    var fileInput = document.querySelector('#mpg-import-database-file');

    if ( !checkButton || !importForm || !fileInput ) {
        return;
    }

    checkButton.addEventListener('click', function(_event) {

        if ( !MPG.helpers.fillSelectedDatabase('#mpg-import-database-form') ) {
            return;
        }

        if ( fileInput.files.length === 0 ) {
            return window.alert('Please select a file on your computer.');
        }

        MPG.helpers.resetImportDatabaseCheck();

        checkButton.disabled = true;
        checkButton.textContent = 'Checking...';

        var xhr = new XMLHttpRequest();

        xhr.addEventListener('readystatechange', function() {

            if ( this.readyState !== 4 ) {
                return;
            }

            checkButton.disabled = false;
            checkButton.textContent = 'Check archive';

            if ( this.status !== 200 ) {
                return MPG.helpers.showImportCheckError(
                    'The server did not answer correctly.'
                );
            }

            var payload;

            try {
                payload = JSON.parse(this.responseText);
            } catch (error) {
                return MPG.helpers.showImportCheckError('The server answer is not valid.');
            }

            if ( payload.error ) {
                return MPG.helpers.showImportCheckError(payload.error);
            }

            MPG.helpers.showImportPlan(payload);

        });

        xhr.open('POST', './analyzeBackup');
        xhr.send(new FormData(importForm));

    });

};

/**
 * Adds event listeners on import options. A change hides the restore summary,
 * because the old summary would not match the new options.
 *
 * @returns {void}
 */
MPG.eventListeners.addImportOptions = function() {

    ['#mpg-import-database-file', '#mpg-rename-database-checkbox', '#mpg-source-database-input']
        .forEach(function(selector) {

            var element = document.querySelector(selector);

            if ( element ) {
                element.addEventListener('change', function(_event) {
                    MPG.helpers.resetImportDatabaseCheck();
                });
            }

        });

};

/**
 * Adds an event listener on "Import database" button.
 * 
 * @returns {void}
 */
MPG.eventListeners.addImportDatabase = function() {

    var importButton = document.querySelector('#mpg-import-database-button');

    if ( !importButton ) {
        return;
    }

    importButton.addEventListener('click', function(event) {

        event.preventDefault();

        if ( !MPG.helpers.fillSelectedDatabase('#mpg-import-database-form') ) {
            return;
        }

        if ( document.querySelector('#mpg-import-database-file').files.length === 0 ) {
            return window.alert('Please select a file on your computer.');
        }

        document.querySelector('#mpg-import-database-form').submit();

    });

};

/**
 * Adds an event listener on each database link, to load its collections.
 *
 * @returns {void}
 */
MPG.eventListeners.addBackupDatabaseLinks = function() {

    document.querySelectorAll('.mpg-database-link').forEach(function(databaseLink) {

        databaseLink.addEventListener('click', function(_event) {
            MPG.helpers.loadExportDatabaseCollections(databaseLink.dataset.databaseName);
        });

    });

};

// When document is ready:
window.addEventListener('DOMContentLoaded', function(_event) {

    MPG.eventListeners.addMenuToggle();
    MPG.eventListeners.addDatabases();
    MPG.eventListeners.addExportSelectAll();
    MPG.eventListeners.addExportDatabase();
    MPG.eventListeners.addCheckImportDatabase();
    MPG.eventListeners.addImportOptions();
    MPG.eventListeners.addImportDatabase();
    MPG.eventListeners.addBackupDatabaseLinks();

    MPG.helpers.navigateOnSamePage();

});

