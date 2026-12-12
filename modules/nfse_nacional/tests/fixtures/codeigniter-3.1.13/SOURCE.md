# CodeIgniter 3.1.13 — test fixture

Unmodified database files from https://github.com/bcit-ci/CodeIgniter/tree/3.1.13/system/database . MIT license headers retained in every file. These files are loaded only by CLI regression tests; the module continues to use the CRM database connection in production.

The test uses PDO SQLite with MySQL-style identifier quoting to reject unknown columns; query compilation/reset is the original CodeIgniter implementation. It does not substitute for a full Perfex/MariaDB deployment test.
