CREATE SCHEMA test_guard;
REVOKE ALL ON SCHEMA test_guard FROM PUBLIC;
CREATE TABLE test_guard.identity (purpose text PRIMARY KEY CHECK (purpose = 'braindump-disposable-tests'));
INSERT INTO test_guard.identity VALUES ('braindump-disposable-tests');
CREATE EXTENSION pgcrypto;
CREATE EXTENSION pgtap;
CREATE EXTENSION plpgsql_check;
