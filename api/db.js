// db.js
const Firebird = require('node-firebird');

const options = {
    host: process.env.AGRINOTE_DB_HOST || 'localhost',
    port: Number(process.env.AGRINOTE_DB_PORT || 3050),
    database: process.env.AGRINOTE_DB_FILE || '/var/firebird/agri.fdb',
    user: process.env.AGRINOTE_DB_USER || 'SYSDBA',
    password: process.env.AGRINOTE_DB_PASSWORD || '',
    role: null,
    pageSize: 4096
};

module.exports = {
    attach: () => new Promise((resolve, reject) => {
        Firebird.attach(options, (err, db) => {
            if (err) reject(err);
            else resolve(db);
        });
    })
};
