-- Execute once on the pesticide search database (agris.fdb), not agri.fdb.
CREATE TABLE AGRIS_UPDATE_INFO (
    ID INTEGER NOT NULL PRIMARY KEY CHECK (ID = 1),
    JSON_DATA BLOB SUB_TYPE TEXT CHARACTER SET UTF8 NOT NULL
);
COMMIT;
