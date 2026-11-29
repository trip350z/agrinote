// masters/variety.js
const db = require('../db');

module.exports = function(app) {

    app.get('/api/variety', async (req, res) => {
        const conn = await db.attach();
        conn.query(`
            SELECT ITEM_ID, VARIETY_ID, VARIETY_NAME
            FROM VARIETY
            ORDER BY ITEM_ID, VARIETY_ID
        `, (err, result) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json(result);
        });
    });

    app.get('/api/variety/:item_id/:variety_id', async (req, res) => {
        const conn = await db.attach();
        conn.query(`
            SELECT * FROM VARIETY
            WHERE ITEM_ID=? AND VARIETY_ID=?
        `, [req.params.item_id, req.params.variety_id], (err, result) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json(result[0] || {});
        });
    });

    app.post('/api/variety', async (req, res) => {
        const { ITEM_ID, VARIETY_NAME } = req.body;
        const conn = await db.attach();

        conn.query(`
            INSERT INTO VARIETY (ITEM_ID, VARIETY_NAME)
            VALUES (?, ?)
        `, [ITEM_ID, VARIETY_NAME], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });

    app.put('/api/variety/:item_id/:variety_id', async (req, res) => {
        const { VARIETY_NAME } = req.body;
        const conn = await db.attach();

        conn.query(`
            UPDATE VARIETY SET VARIETY_NAME=?
            WHERE ITEM_ID=? AND VARIETY_ID=?
        `, [VARIETY_NAME, req.params.item_id, req.params.variety_id], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });

    app.delete('/api/variety/:item_id/:variety_id', async (req, res) => {
        const conn = await db.attach();
        conn.query(`
            DELETE FROM VARIETY
            WHERE ITEM_ID=? AND VARIETY_ID=?
        `, [req.params.item_id, req.params.variety_id], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });
};
