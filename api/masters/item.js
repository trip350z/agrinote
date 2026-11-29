// masters/item.js
const db = require('../db');

module.exports = function(app) {

    app.get('/api/item', async (req, res) => {
        const conn = await db.attach();
        conn.query("SELECT ITEM_ID, ITEM_NAME FROM ITEM ORDER BY ITEM_ID", (err, result) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json(result);
        });
    });

    app.get('/api/item/:id', async (req, res) => {
        const conn = await db.attach();
        conn.query("SELECT * FROM ITEM WHERE ITEM_ID = ?", [req.params.id], (err, result) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json(result[0] || {});
        });
    });

    app.post('/api/item', async (req, res) => {
        const { ITEM_NAME } = req.body;
        const conn = await db.attach();
        conn.query("INSERT INTO ITEM (ITEM_NAME) VALUES (?)", [ITEM_NAME], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });

    app.put('/api/item/:id', async (req, res) => {
        const { ITEM_NAME } = req.body;
        const conn = await db.attach();
        conn.query("UPDATE ITEM SET ITEM_NAME=? WHERE ITEM_ID=?", [ITEM_NAME, req.params.id], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });

    app.delete('/api/item/:id', async (req, res) => {
        const conn = await db.attach();
        conn.query("DELETE FROM ITEM WHERE ITEM_ID=?", [req.params.id], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });
};
