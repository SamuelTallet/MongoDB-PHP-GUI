# Free MongoDB GUI powered by PHP

Visually administrate your MongoDB database. Create, read, update & delete your documents.<br>
Query your MongoDB database with a [relax JSON syntax](#relaxed-json), regular expressions & SQL statements.<br>
Autocompletion is available for collection fields, MongoDB & SQL keywords via [key shortcuts](#key-shortcuts).<br>
Export documents to JSON. Import documents from JSON. Export and import a full database with MongoDB Database Tools. Manage indexes. Manage users, etc.

## Screenshots

![MongoDB PHP GUI - Visualize Database](https://raw.githubusercontent.com/SamuelTallet/MongoDB-PHP-GUI/master/docs/screenshots/visualize-database.png)

![MongoDB PHP GUI - Query Documents](https://raw.githubusercontent.com/SamuelTallet/MongoDB-PHP-GUI/master/docs/screenshots/query-documents.png)

## Installation

### Docker (PHP built-in server)
1. In a case of an upgrade, run `docker pull samueltallet/mongodb-php-gui`<br>
2. Always run `docker run --add-host localhost:172.17.0.1 --publish 5000:5000 --rm samueltallet/mongodb-php-gui`<br>
3. Open your browser at this address: http://127.0.0.1:5000/ to access GUI.

#### Build and run the image locally (to test a branch or a pull request)

1. At the project root, build the image with a local name: `docker build -t mongodb-php-gui:local .`
2. Check that the archive tools are in the image (needed by the "Backup database" page): `docker run --rm --entrypoint mongodump mongodb-php-gui:local --version` and `docker run --rm --entrypoint mongorestore mongodb-php-gui:local --version`.
3. Start a MongoDB server that the container can reach. Two options:
   - MongoDB runs on your machine. Be sure that MongoDB accepts connections from Docker (for example `mongod --bind_ip_all`). On Linux, run `docker run --add-host localhost:172.17.0.1 --publish 5000:5000 --rm mongodb-php-gui:local` (172.17.0.1 is the Docker bridge address). With Docker Desktop (macOS, Windows), use `--add-host localhost:host-gateway` instead.
   - MongoDB runs in a second container on the same Docker network:<br>
     `docker network create mpg-test`<br>
     `docker run --detach --name mpg-mongo --network mpg-test mongo:8`<br>
     `docker run --network mpg-test --publish 5000:5000 --rm mongodb-php-gui:local`<br>
     Then log in with host `mpg-mongo` and port `27017`.
4. Open your browser at http://127.0.0.1:5000/ and log in with a MongoDB URI (`mongodb://user:pass@host:port/db`) or with the User, Password, Host, Port and Database fields. If your MongoDB server has no authentication, leave User and Password empty (for example host `localhost` or `mpg-mongo`, port `27017`).
5. Open the "Backup database" page to test export and import on a test database.

### Apache HTTP server
1. Clone current repository in a folder served by Apache.
2. Be sure to have PHP >= 8.4 with [MongoDB extension](https://www.php.net/manual/en/mongodb.installation.php) enabled.
3. Check that `rewrite_module` module is enabled in your Apache configuration.
4. Be sure to have `AllowOverride All` in your Apache (virtual host) configuration.
5. Run `composer install` at project's root directory to install all PHP dependencies.
6. Optionnaly, if you want to query DB with SQL, you must have [Java JDK](https://jdk.java.net/) installed.
7. Optionnaly, if you want to export and import a full database, you must have [MongoDB Database Tools](https://www.mongodb.com/docs/database-tools/) installed (`mongodump` and `mongorestore` binaries in `PATH`). The Docker image already includes them.
8. Open your browser at Apache server URL to access GUI.

## Usage

### Backup database

The "Backup database" page exports a full database to a gzipped `mongodump` archive and restores a `mongodump` archive with `mongorestore`. MongoDB Database Tools are required for this feature (optional for the other pages):

- Docker image: already installed (`mongodb-tools` Alpine package).
- Debian/Ubuntu: `sudo apt install mongodb-database-tools`.
- macOS (Homebrew): `brew install mongodb-database-tools`.

The export button is shown only if `mongodump` is found on the server. The import button is shown only if `mongorestore` is found on the server.

Select a database, then choose the collections to export. All collections are selected by default. Unchecked collections are not written in the archive. The archive is named `mongodump-<database>-<date>.archive.gz`.

Before an import, click "Check archive": the page lists the collections in the archive and tells you which target collections already exist. No collection is dropped and no existing document is deleted. The restore only adds documents. A document that has the same `_id` as an existing one is not replaced: `mongorestore` reports an error for it, and the page shows that error.

### Query Syntax

#### Relaxed JSON

MongoDB PHP GUI supports a relaxed JSON syntax. In practice, this query:

```js
city: New York
```

Will produce same result that:

```js
{ "city": "New York" }
```

#### Regular Expressions

Imagine you want to find all the US cities starting with "San An". This query:

```js
city: /^San An/
```

Will output:
- San Antonio (FL)
- San Angelo (TX)
- ...

#### SQL Statements

If Java JDK is installed, you can query MongoDB with SQL statements such as:

```sql
SELECT * FROM Cities WHERE state = "CA"
```

### Key Shortcuts

<kbd>Ctrl + Space</kbd> Autocomplete the query<br>
<kbd>Ctrl + *</kbd> Count doc(s) matching the query<br>
<kbd>Ctrl + Enter</kbd> Find doc(s) matching the query

## Credits

This GUI uses [Limber](https://github.com/nimbly/Limber), [Capsule](https://github.com/nimbly/Capsule), [Font Awesome](https://fontawesome.com/), [Bootstrap](https://getbootstrap.com/), [CodeMirror](https://github.com/codemirror/codemirror), [jsonic](https://github.com/jsonicjs/jsonic), [JsonView](https://github.com/pgrabovets/json-view), [MongoDB PHP library](https://github.com/mongodb/mongo-php-library), [vis.js](https://github.com/visjs) and [SQL to MongoDB Query Converter](https://github.com/vincentrussell/sql-to-mongo-db-query-converter). Leaf icon was made by [Freepik](https://www.freepik.com) from [Flaticon](https://www.flaticon.com).

## Funding

If you find this GUI useful, [donate](https://www.paypal.me/SamuelTallet) at least one dollar to support its development. Thank you to all! ❤️

## Copyright

© 2025 Samuel Tallet
