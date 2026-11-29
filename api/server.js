// server.js
const express = require('express');
const app = express();
const cors = require('cors');

app.use(cors());
app.use(express.json());

// マスタ API 読み込み
require('./masters/field')(app);
require('./masters/item')(app);
require('./masters/variety')(app);
require('./masters/work_master')(app);
require('./masters/fertilizer')(app);
require('./masters/pesticide')(app);

// 起動
app.listen(3000, () => {
    console.log("Agrinote API running on port 3000");
});
