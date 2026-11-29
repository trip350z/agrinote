// masters/pesticide.js
const db = require('../db');

module.exports = function(app) {

    app.get('/api/pesticide', async (req, res) => {
        const conn = await db.attach();
        conn.query("SELECT PESTICIDE_ID, PESTICIDE_NAME, DILUTION FROM PESTICIDE ORDER BY PESTICIDE_ID", (err, result) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json(result);
        });
    });

    app.post('/api/pesticide', async (req, res) => {
        const { PESTICIDE_NAME, DILUTION } = req.body;
        const conn = await db.attach();
        conn.query(`
            INSERT INTO PESTICIDE (PESTICIDE_NAME, DILUTION)
            VALUES (?, ?)
        `, [PESTICIDE_NAME, DILUTION], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });

    app.put('/api/pesticide/:id', async (req, res) => {
        const { PESTICIDE_NAME, DILUTION } = req.body;
        const conn = await db.attach();
        conn.query(`
            UPDATE PESTICIDE SET PESTICIDE_NAME=?, DILUTION=?
            WHERE PESTICIDE_ID=?
        `, [PESTICIDE_NAME, DILUTION, req.params.id], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });

    app.delete('/api/pesticide/:id', async (req, res) => {
        const conn = await db.attach();
        conn.query("DELETE FROM PESTICIDE WHERE PESTICIDE_ID=?", [req.params.id], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });
};
