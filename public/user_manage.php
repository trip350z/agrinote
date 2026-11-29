<?php
require __DIR__ . '/includes/admin_guard.php';
require_once __DIR__ . '/../config/db.php';
$dbh = getDB();

if (empty($_SESSION['user_delete_csrf'])) {
    $_SESSION['user_delete_csrf'] = bin2hex(random_bytes(32));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['user_delete_csrf'], $token)) {
        http_response_code(403);
        exit('確認情報が無効です。画面を再読み込みしてください。');
    }
    $uid = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    try {
        $dbh->beginTransaction();
        // セッションに残った権限だけでは削除を許可しない。
        $check = $dbh->prepare('SELECT ROLE FROM USERS WHERE USER_ID = ?');
        $check->execute([$_SESSION['user_id']]);
        $currentRole = $check->fetchColumn();
        $check->closeCursor();
        if ($currentRole !== 'ADMIN') {
            throw new RuntimeException('ユーザーを削除する権限がありません。');
        }
        if (!$uid) {
            throw new RuntimeException('削除するユーザーが正しく指定されていません。');
        }
        if ($uid === (int)$_SESSION['user_id']) {
            throw new RuntimeException('ログイン中のユーザーは削除できません。');
        }
        $delete = $dbh->prepare("DELETE FROM USERS WHERE USER_ID = ? AND (ROLE IS NULL OR ROLE <> 'ADMIN' OR (SELECT COUNT(*) FROM USERS WHERE ROLE = 'ADMIN') > 1)");
        $delete->execute([$uid]);
        if ($delete->rowCount() !== 1) {
            throw new RuntimeException('対象が存在しないか、最後の管理者のため削除できません。');
        }
        $dbh->commit();
        $_SESSION['user_manage_notice'] = 'ユーザーを削除しました。';
    } catch (Throwable $e) {
        if ($dbh->inTransaction()) $dbh->rollBack();
        $_SESSION['user_manage_notice'] = $e instanceof PDOException
            ? 'ユーザーを削除できませんでした。関連データやデータベースの状態を確認してください。'
            : $e->getMessage();
    }
    header('Location: user_manage.php');
    exit;
}
$notice = $_SESSION['user_manage_notice'] ?? '';
unset($_SESSION['user_manage_notice']);

// ★ ユーザー一覧取得
$sql = "SELECT USER_ID, USERNAME, DISPLAY_NAME, ROLE FROM USERS ORDER BY USER_ID";
$stmt = $dbh->prepare($sql);
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ★ 新規登録処理
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_user"])) {

    $username = $_POST["username"];
    $display = $_POST["display_name"];
    $role = $_POST["role"];
    $password = $_POST["password"];

    if ($username && $password) {
        $hash = password_hash($password, PASSWORD_DEFAULT);

        $sql = "INSERT INTO USERS (USERNAME, PASSWORD_HASH, DISPLAY_NAME, ROLE)
                VALUES (?, ?, ?, ?)";
        $stmt = $dbh->prepare($sql);
        $stmt->execute([$username, $hash, $display, $role]);
    }

    header("Location: user_manage.php");
    exit;
}

// ★ 編集処理
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["edit_user"])) {

    $uid = $_POST["user_id"];
    $display = $_POST["display_name"];
    $role = $_POST["role"];

    $sql = "UPDATE USERS SET DISPLAY_NAME = ?, ROLE = ? WHERE USER_ID = ?";
    $stmt = $dbh->prepare($sql);
    $stmt->execute([$display, $role, $uid]);

    header("Location: user_manage.php");
    exit;
}

// ★ パスワード変更
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["change_pass"])) {

    $uid = $_POST["user_id"];
    $password = $_POST["password"];

    if ($password) {
        $hash = password_hash($password, PASSWORD_DEFAULT);

        $sql = "UPDATE USERS SET PASSWORD_HASH = ? WHERE USER_ID = ?";
        $stmt = $dbh->prepare($sql);
        $stmt->execute([$hash, $uid]);
        rememberRevokeUser($dbh,(int)$uid);
    }

    header("Location: user_manage.php");
    exit;
}

?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#287257">
<title>ユーザー管理</title>

<link rel="stylesheet" href="css/style.css">
<link rel="stylesheet" href="css/menu.css">
<script src="js/menu.js"></script>

<link rel="stylesheet" href="css/modern.css?v=3">
</head>
<body class="menu-fixed">

<!-- ★ ヘッダー -->
<div class="header">
    <div class="header-left">
        <span class="header-title">ユーザー管理</span>
    </div>
</div>

<div class="main">

    <!-- ★ 左メニュー（固定） -->
    <?php require __DIR__ . '/includes/navigation.php'; ?>
<!-- ★ 中央ペイン -->
    <div class="center-pane">
<div class="page-heading"><div><div class="eyebrow">TEAM SETTINGS</div><h1>ユーザー管理</h1><p>一緒に働くメンバーのアカウントを管理します。</p></div></div>

        <!-- ★ ユーザー一覧 -->
        <div class="modern-card">
            <h2>ユーザー一覧</h2>
            <?php if ($notice !== ''): ?>
            <p role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <table>
                <tr>
                    <th>ID</th>
                    <th>ユーザー名</th>
                    <th>表示名</th>
                    <th>権限</th>
                    <th>操作</th>
                </tr>

                <?php foreach ($users as $u): ?>
                <tr>
                    <td><?= $u["USER_ID"] ?></td>
                    <td><?= htmlspecialchars($u["USERNAME"]) ?></td>
                    <td><?= htmlspecialchars($u["DISPLAY_NAME"]) ?></td>
                    <td><?= $u["ROLE"] ?></td>
                    <td>
                        <button class="btn-secondary"
                            onclick="openEditModal(<?= $u['USER_ID'] ?>,
                                                   '<?= htmlspecialchars($u['DISPLAY_NAME']) ?>',
                                                   '<?= $u['ROLE'] ?>')">
                            編集
                        </button>

                        <button class="btn-danger"
                            onclick="openPassModal(<?= $u['USER_ID'] ?>)">
                            パスワード変更
                        </button>
                        <?php if ((int)$u['USER_ID'] !== (int)$_SESSION['user_id']): ?>
                        <form method="post" style="display:inline-block;margin:0"
                              data-username="<?= htmlspecialchars($u['USERNAME'], ENT_QUOTES, 'UTF-8') ?>"
                              onsubmit="return confirm('ユーザー「' + this.dataset.username + '」を削除しますか？この操作は取り消せません。');">
                            <input type="hidden" name="delete_user" value="1">
                            <input type="hidden" name="user_id" value="<?= (int)$u['USER_ID'] ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['user_delete_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                            <button type="submit" class="btn-danger">削除</button>
                        </form>
                        <?php else: ?>
                        <small>ログイン中</small>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <!-- ★ 新規登録 -->
        <div class="modern-card">
            <h2>新規ユーザー登録</h2>

            <form method="post">
                <input type="hidden" name="add_user" value="1">

                <div class="form-row">
                    <label>ユーザー名</label>
                    <input type="text" name="username" required>
                </div>

                <div class="form-row">
                    <label>表示名</label>
                    <input type="text" name="display_name">
                </div>

                <div class="form-row">
                    <label>権限</label>
                    <select name="role">
                        <option value="USER">USER</option>
                        <option value="ADMIN">ADMIN</option>
                    </select>
                </div>

                <div class="form-row">
                    <label>パスワード</label>
                    <input type="password" name="password" required>
                </div>

                <button class="btn-primary">登録</button>
            </form>
        </div>

    </div>
</div>

<!-- ★ 編集モーダル -->
<div id="edit-modal" class="modal-overlay">
    <div class="modal">
        <h2>ユーザー編集</h2>

        <form method="post">
            <input type="hidden" name="edit_user" value="1">
            <input type="hidden" id="edit_user_id" name="user_id">

            <div class="form-row">
                <label>表示名</label>
                <input type="text" id="edit_display_name" name="display_name">
            </div>

            <div class="form-row">
                <label>権限</label>
                <select id="edit_role" name="role">
                    <option value="USER">USER</option>
                    <option value="ADMIN">ADMIN</option>
                </select>
            </div>

            <button class="btn-primary">更新</button>
            <button class="btn-secondary" type="button" onclick="closeEditModal()">閉じる</button>
        </form>
    </div>
</div>

<!-- ★ パスワード変更モーダル -->
<div id="pass-modal" class="modal-overlay">
    <div class="modal">
        <h2>パスワード変更</h2>

        <form method="post">
            <input type="hidden" name="change_pass" value="1">
            <input type="hidden" id="pass_user_id" name="user_id">

            <div class="form-row">
                <label>新PW</label>
                <input type="password" name="password" required>
            </div>

            <button class="btn-primary">変更</button>
            <button class="btn-secondary" type="button" onclick="closePassModal()">閉じる</button>
        </form>
    </div>
</div>

<script>
function openEditModal(id, display, role) {
    document.getElementById("edit_user_id").value = id;
    document.getElementById("edit_display_name").value = display;
    document.getElementById("edit_role").value = role;
    document.getElementById("edit-modal").style.display = "flex";
}
function closeEditModal() {
    document.getElementById("edit-modal").style.display = "none";
}

function openPassModal(id) {
    document.getElementById("pass_user_id").value = id;
    document.getElementById("pass-modal").style.display = "flex";
}
function closePassModal() {
    document.getElementById("pass-modal").style.display = "none";
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
