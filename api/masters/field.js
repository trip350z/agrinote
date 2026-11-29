// masters/field.js
const db = require('../db');

module.exports = function(app) {

    // 全件取得
    app.get('/api/field', async (req, res) => {
        const conn = await db.attach();
        conn.query("SELECT FIELD_ID, FIELD_NAME, LENGTH_X, LENGTH_Y FROM FIELD ORDER BY FIELD_ID", (err, result) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json(result);
        });
    });

    // 1件取得
    app.get('/api/field/:id', async (req, res) => {
        const conn = await db.attach();
        conn.query("SELECT * FROM FIELD WHERE FIELD_ID = ?", [req.params.id], (err, result) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json(result[0] || {});
        });
    });

    // 新規登録
    app.post('/api/field', async (req, res) => {
        const { FIELD_NAME, LENGTH_X, LENGTH_Y } = req.body;
        const conn = await db.attach();

        conn.query(`
            INSERT INTO FIELD (FIELD_NAME, LENGTH_X, LENGTH_Y)
            VALUES (?, ?, ?)
        `, [FIELD_NAME, LENGTH_X, LENGTH_Y], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });

    // 更新
    app.put('/api/field/:id', async (req, res) => {
        const { FIELD_NAME, LENGTH_X, LENGTH_Y } = req.body;
        const conn = await db.attach();

        conn.query(`
            UPDATE FIELD SET FIELD_NAME=?, LENGTH_X=?, LENGTH_Y=?
            WHERE FIELD_ID=?
        `, [FIELD_NAME, LENGTH_X, LENGTH_Y, req.params.id], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });

    // 削除
    app.delete('/api/field/:id', async (req, res) => {
        const conn = await db.attach();
        conn.query("DELETE FROM FIELD WHERE FIELD_ID=?", [req.params.id], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });
};
