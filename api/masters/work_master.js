// masters/work_master.js
const db = require('../db');

module.exports = function(app) {

    app.get('/api/work_master', async (req, res) => {
        const conn = await db.attach();
        conn.query("SELECT WORK_ID, WORK_NAME FROM WORK_MASTER ORDER BY WORK_ID", (err, result) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json(result);
        });
    });

    app.post('/api/work_master', async (req, res) => {
        const { WORK_NAME } = req.body;
        const conn = await db.attach();
        conn.query("INSERT INTO WORK_MASTER (WORK_NAME) VALUES (?)", [WORK_NAME], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });

    app.put('/api/work_master/:id', async (req, res) => {
        const { WORK_NAME } = req.body;
        const conn = await db.attach();
        conn.query("UPDATE WORK_MASTER SET WORK_NAME=? WHERE WORK_ID=?", [WORK_NAME, req.params.id], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });

    app.delete('/api/work_master/:id', async (req, res) => {
        const conn = await db.attach();
        conn.query("DELETE FROM WORK_MASTER WHERE WORK_ID=?", [req.params.id], (err) => {
            conn.detach();
            if (err) return res.status(500).json({ error: err.message });
            res.json({ status: "ok" });
        });
    });
};
