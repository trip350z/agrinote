// masters/fertilizer.js
const db = require('../db');

module.exports = function(app) {

    app.get('/api/fertilizer', async (req, res) => {
        const conn = await db.attach();
        conn.query("SELECT FERTILIZER_ID, FERTILIZER_NAME FROM FERTILIZER ORDER BY FERTILIZER_ID", (err, result) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json(result);
        });
    });

    app.post('/api/fertilizer', async (req, res) => {
        const { FERTILIZER_NAME } = req.body;
        const conn = await db.attach();
        conn.query("INSERT INTO FERTILIZER (FERTILIZER_NAME) VALUES (?)", [FERTILIZER_NAME], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });

    app.put('/api/fertilizer/:id', async (req, res) => {
        const { FERTILIZER_NAME } = req.body;
        const conn = await db.attach();
        conn.query("UPDATE FERTILIZER SET FERTILIZER_NAME=? WHERE FERTILIZER_ID=?", [FERTILIZER_NAME, req.params.id], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });

    app.delete('/api/fertilizer/:id', async (req, res) => {
        const conn = await db.attach();
        conn.query("DELETE FROM FERTILIZER WHERE FERTILIZER_ID=?", [req.params.id], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });
};
