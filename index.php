<?php
// Запускаем сессию, чтобы запоминать вошедшего пользователя
session_start();

// Подключаемся к базе данных SQLite
$db = new PDO('sqlite:blog.db');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Создаем таблицы при первом запуске
$db->exec("CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT UNIQUE,
    password TEXT
)");

$db->exec("CREATE TABLE IF NOT EXISTS posts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    title TEXT,
    content TEXT,
    tags TEXT,
    is_private INTEGER DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$db->exec("CREATE TABLE IF NOT EXISTS subscriptions (
    follower_id INTEGER,
    author_id INTEGER,
    PRIMARY KEY (follower_id, author_id)
)");

$db->exec("CREATE TABLE IF NOT EXISTS access_requests (
    post_id INTEGER,
    user_id INTEGER,
    status TEXT,
    PRIMARY KEY (post_id, user_id)
)");

$db->exec("CREATE TABLE IF NOT EXISTS comments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id INTEGER,
    user_id INTEGER,
    text TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$message = "";
$current_user_id = $_SESSION['user_id'] ?? null;
$current_username = $_SESSION['username'] ?? null;

// --- ОБРАБОТКА ФОРМ И ДЕЙСТВИЙ ---

// 1. Регистрация
if (isset($_POST['register'])) {
    $login = trim($_POST['username']);
    $pass = password_hash($_POST['password'], PASSWORD_DEFAULT);
    try {
        $stmt = $db->prepare("INSERT INTO users (username, password) VALUES (?, ?)");
        $stmt->execute([$login, $pass]);
        $message = "Аккаунт создан! Теперь введите данные и нажмите «Войти».";
    } catch (Exception $e) {
        $message = "Такой логин уже занят, выберите другой.";
    }
}

// 2. Вход
if (isset($_POST['login'])) {
    $login = trim($_POST['username']);
    $pass = $_POST['password'];
    $stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$login]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($pass, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        header("Location: index.php");
        exit;
    } else {
        $message = "Неверный логин или пароль!";
    }
}

// 3. Выход
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit;
}

// 4. Создание поста
if (isset($_POST['create_post']) && $current_user_id) {
    $title = trim($_POST['title']);
    $content = trim($_POST['content']);
    $tags = trim($_POST['tags']);
    $is_private = isset($_POST['is_private']) ? 1 : 0;

    $stmt = $db->prepare("INSERT INTO posts (user_id, title, content, tags, is_private) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$current_user_id, $title, $content, $tags, $is_private]);
    header("Location: index.php");
    exit;
}

// 5. Обновление поста
if (isset($_POST['update_post']) && $current_user_id) {
    $post_id = (int)$_POST['post_id'];
    $title = trim($_POST['title']);
    $content = trim($_POST['content']);
    $tags = trim($_POST['tags']);
    $is_private = isset($_POST['is_private']) ? 1 : 0;

    $stmt = $db->prepare("UPDATE posts SET title = ?, content = ?, tags = ?, is_private = ? WHERE id = ? AND user_id = ?");
    $stmt->execute([$title, $content, $tags, $is_private, $post_id, $current_user_id]);
    header("Location: index.php");
    exit;
}

// 6. Удаление поста
if (isset($_GET['delete_post']) && $current_user_id) {
    $post_id = (int)$_GET['delete_post'];
    $stmt = $db->prepare("DELETE FROM posts WHERE id = ? AND user_id = ?");
    $stmt->execute([$post_id, $current_user_id]);
    header("Location: index.php");
    exit;
}

// 7. Подписка / отписка
if (isset($_GET['toggle_sub']) && $current_user_id) {
    $author_id = (int)$_GET['toggle_sub'];
    if ($author_id !== $current_user_id) {
        $check = $db->prepare("SELECT * FROM subscriptions WHERE follower_id = ? AND author_id = ?");
        $check->execute([$current_user_id, $author_id]);
        if ($check->fetch()) {
            $del = $db->prepare("DELETE FROM subscriptions WHERE follower_id = ? AND author_id = ?");
            $del->execute([$current_user_id, $author_id]);
        } else {
            $add = $db->prepare("INSERT INTO subscriptions (follower_id, author_id) VALUES (?, ?)");
            $add->execute([$current_user_id, $author_id]);
        }
    }
    header("Location: index.php");
    exit;
}

// 8. Запрос доступа к скрытому посту
if (isset($_GET['request_access']) && $current_user_id) {
    $post_id = (int)$_GET['request_access'];
    $stmt = $db->prepare("INSERT OR IGNORE INTO access_requests (post_id, user_id, status) VALUES (?, ?, 'pending')");
    $stmt->execute([$post_id, $current_user_id]);
    header("Location: index.php");
    exit;
}

// 9. Одобрение запроса автором
if (isset($_GET['approve_post']) && isset($_GET['approve_user']) && $current_user_id) {
    $post_id = (int)$_GET['approve_post'];
    $req_user = (int)$_GET['approve_user'];
    $stmt = $db->prepare("UPDATE access_requests SET status = 'approved' WHERE post_id = ? AND user_id = ?");
    $stmt->execute([$post_id, $req_user]);
    header("Location: index.php");
    exit;
}

// 10. Добавление комментария
if (isset($_POST['add_comment']) && $current_user_id) {
    $post_id = (int)$_POST['post_id'];
    $text = trim($_POST['comment_text']);
    if ($text !== "") {
        $stmt = $db->prepare("INSERT INTO comments (post_id, user_id, text) VALUES (?, ?, ?)");
        $stmt->execute([$post_id, $current_user_id, $text]);
    }
    header("Location: index.php");
    exit;
}

// Данные редактируемого поста
$edit_post = null;
if (isset($_GET['edit_post']) && $current_user_id) {
    $stmt = $db->prepare("SELECT * FROM posts WHERE id = ? AND user_id = ?");
    $stmt->execute([(int)$_GET['edit_post'], $current_user_id]);
    $edit_post = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Статистика пользователя для боковой панели
$my_posts_count = 0;
$my_subs_count = 0;
if ($current_user_id) {
    $st1 = $db->prepare("SELECT COUNT(*) FROM posts WHERE user_id = ?");
    $st1->execute([$current_user_id]);
    $my_posts_count = $st1->fetchColumn();

    $st2 = $db->prepare("SELECT COUNT(*) FROM subscriptions WHERE follower_id = ?");
    $st2->execute([$current_user_id]);
    $my_subs_count = $st2->fetchColumn();
}

// Фильтрация постов
$filter = $_GET['filter'] ?? 'all';
$tag_filter = trim($_GET['tag'] ?? '');

$sql = "SELECT posts.*, users.username FROM posts JOIN users ON posts.user_id = users.id WHERE 1=1";
$params = [];

if ($filter === 'subs' && $current_user_id) {
    $sql .= " AND posts.user_id IN (SELECT author_id FROM subscriptions WHERE follower_id = ?)";
    $params[] = $current_user_id;
}

if ($tag_filter !== '') {
    $sql .= " AND posts.tags LIKE ?";
    $params[] = "%$tag_filter%";
}

$sql .= " ORDER BY posts.created_at DESC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PulseBlog — Платформа для блогов</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header>
    <a href="index.php" class="logo">✦ PulseBlog</a>
    <div class="user-nav">
        <?php if ($current_user_id): ?>
            <div class="avatar" style="width:32px; height:32px; font-size:13px;">
                <?= substr($current_username, 0, 1) ?>
            </div>
            <span><?= htmlspecialchars($current_username) ?></span>
            <a href="?logout=1" class="btn btn-outline btn-sm">Выйти</a>
        <?php else: ?>
            <span style="color: var(--text-muted);">Гостевой просмотр</span>
        <?php endif; ?>
    </div>
</header>

<div class="layout">
    <!-- ЛЕВАЯ КОЛОНКА: ОСНОВНАЯ ЛЕНТА -->
    <main>
        <?php if ($message): ?>
            <div class="msg"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <?php if ($current_user_id): ?>
            <!-- Уведомления о запросах к закрытым постам -->
            <?php
            $req_stmt = $db->prepare("
                SELECT access_requests.post_id, access_requests.user_id, users.username, posts.title 
                FROM access_requests 
                JOIN posts ON access_requests.post_id = posts.id 
                JOIN users ON access_requests.user_id = users.id 
                WHERE posts.user_id = ? AND access_requests.status = 'pending'
            ");
            $req_stmt->execute([$current_user_id]);
            $pending_requests = $req_stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>
            <?php if ($pending_requests): ?>
                <div class="card" style="border-left: 4px solid #f59e0b;">
                    <h3>🔔 Запросы доступа к вашим записям</h3>
                    <?php foreach ($pending_requests as $req): ?>
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-top:10px; padding-top:10px; border-top:1px solid #eee;">
                            <span><b><?= htmlspecialchars($req['username']) ?></b> хочет прочитать «<?= htmlspecialchars($req['title']) ?>»</span>
                            <a class="btn btn-green btn-sm" href="?approve_post=<?= $req['post_id'] ?>&approve_user=<?= $req['user_id'] ?>">Разрешить</a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Форма создания или редактирования поста -->
            <div class="card">
                <h3><?= $edit_post ? '✏️ Редактировать запись' : '✍️ Новая запись' ?></h3>
                <form method="POST">
                    <?php if ($edit_post): ?>
                        <input type="hidden" name="post_id" value="<?= $edit_post['id'] ?>">
                    <?php endif; ?>
                    <input type="text" name="title" placeholder="Придумайте яркий заголовок..." value="<?= htmlspecialchars($edit_post['title'] ?? '') ?>" required>
                    <textarea name="content" rows="4" placeholder="О чем хотите рассказать?" required><?= htmlspecialchars($edit_post['content'] ?? '') ?></textarea>
                    <input type="text" name="tags" placeholder="Теги через запятую (например: жизнь, код, мысли)" value="<?= htmlspecialchars($edit_post['tags'] ?? '') ?>">
                    
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_private" <?= (!empty($edit_post['is_private'])) ? 'checked' : '' ?>>
                        Сделать пост скрытым («только по запросу»)
                    </label>

                    <div style="display:flex; gap:10px;">
                        <?php if ($edit_post): ?>
                            <button type="submit" name="update_post" class="btn-green">Сохранить изменения</button>
                            <a href="index.php" class="btn btn-outline">Отмена</a>
                        <?php else: ?>
                            <button type="submit" name="create_post">Опубликовать запись</button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- ЛЕНТА ПОСТОВ -->
        <?php if (empty($posts)): ?>
            <div class="card" style="text-align:center; color:var(--text-muted); padding:40px;">
                <p>Записей пока нет. Будьте первым, кто опубликует пост!</p>
            </div>
        <?php endif; ?>

        <?php foreach ($posts as $post): ?>
            <?php
            $can_view = true;
            $request_status = null;

            if ($post['is_private'] == 1) {
                $can_view = false;
                if ($current_user_id == $post['user_id']) {
                    $can_view = true;
                } elseif ($current_user_id) {
                    $st = $db->prepare("SELECT status FROM access_requests WHERE post_id = ? AND user_id = ?");
                    $st->execute([$post['id'], $current_user_id]);
                    $row = $st->fetch(PDO::FETCH_ASSOC);
                    if ($row) {
                        $request_status = $row['status'];
                        if ($request_status === 'approved') {
                            $can_view = true;
                        }
                    }
                }
            }

            $is_subscribed = false;
            if ($current_user_id && $current_user_id != $post['user_id']) {
                $sub_st = $db->prepare("SELECT 1 FROM subscriptions WHERE follower_id = ? AND author_id = ?");
                $sub_st->execute([$current_user_id, $post['user_id']]);
                $is_subscribed = (bool)$sub_st->fetch();
            }
            ?>

            <article class="card post-card">
                <div class="post-header">
                    <div class="author-info">
                        <div class="avatar"><?= strtoupper(substr($post['username'], 0, 1)) ?></div>
                        <div class="post-meta">
                            <span class="author-name">
                                <?= htmlspecialchars($post['username']) ?>
                                <?php if ($post['is_private']): ?>
                                    <span class="badge-private">🔒 По запросу</span>
                                <?php endif; ?>
                            </span>
                            <span class="post-date"><?= $post['created_at'] ?></span>
                        </div>
                    </div>

                    <?php if ($current_user_id && $current_user_id != $post['user_id']): ?>
                        <a href="?toggle_sub=<?= $post['user_id'] ?>" class="btn btn-sm <?= $is_subscribed ? 'btn-outline' : 'btn-green' ?>">
                            <?= $is_subscribed ? '✓ Вы подписаны' : '+ Подписаться' ?>
                        </a>
                    <?php endif; ?>
                </div>

                <h2 class="post-title"><?= htmlspecialchars($post['title']) ?></h2>

                <?php if ($can_view): ?>
                    <div class="post-text"><?= nl2br(htmlspecialchars($post['content'])) ?></div>

                    <?php if (!empty($post['tags'])): ?>
                        <div class="tags-list">
                            <?php foreach (explode(',', $post['tags']) as $tag): ?>
                                <?php $t = trim($tag); if ($t !== ''): ?>
                                    <a class="tag" href="?tag=<?= urlencode($t) ?>">#<?= htmlspecialchars($t) ?></a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($current_user_id == $post['user_id']): ?>
                        <div style="display:flex; gap:8px; margin-bottom:10px;">
                            <a href="?edit_post=<?= $post['id'] ?>" class="btn btn-outline btn-sm">✏️ Изменить</a>
                            <a href="?delete_post=<?= $post['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Удалить эту запись?')">🗑️ Удалить</a>
                        </div>
                    <?php endif; ?>

                    <!-- Комментарии -->
                    <div class="comments">
                        <?php
                        $c_stmt = $db->prepare("SELECT comments.*, users.username FROM comments JOIN users ON comments.user_id = users.id WHERE post_id = ? ORDER BY created_at ASC");
                        $c_stmt->execute([$post['id']]);
                        $comments = $c_stmt->fetchAll(PDO::FETCH_ASSOC);
                        ?>
                        <div class="comments-title">💬 Комментарии (<?= count($comments) ?>)</div>
                        
                        <?php foreach ($comments as $c): ?>
                            <div class="comment-item">
                                <b><?= htmlspecialchars($c['username']) ?>:</b> <?= htmlspecialchars($c['text']) ?>
                            </div>
                        <?php endforeach; ?>

                        <?php if ($current_user_id): ?>
                            <form method="POST" style="display:flex; gap:8px; margin-top:10px;">
                                <input type="hidden" name="post_id" value="<?= $post['id'] ?>">
                                <input type="text" name="comment_text" placeholder="Написать комментарий..." required style="margin:0;">
                                <button type="submit" name="add_comment" class="btn-sm">Отправить</button>
                            </form>
                        <?php endif; ?>
                    </div>

                <?php else: ?>
                    <div class="private-box">
                        <p style="margin-bottom:10px;">Эта запись скрыта настройками приватности автора.</p>
                        <?php if (!$current_user_id): ?>
                            <small>Войдите в профиль справа, чтобы запросить доступ к чтению.</small>
                        <?php elseif ($request_status === 'pending'): ?>
                            <button class="btn-sm" disabled style="opacity:0.6;">⏳ Запрос отправлен автору</button>
                        <?php else: ?>
                            <a href="?request_access=<?= $post['id'] ?>" class="btn btn-sm">Запросить доступ</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </main>

    <!-- ПРАВАЯ КОЛОНКА: ПРОФИЛЬ И ФИЛЬТРЫ -->
    <aside>
        <?php if (!$current_user_id): ?>
            <div class="card">
                <h3>👋 Добро пожаловать</h3>
                <p style="font-size:13px; color:var(--text-muted); margin-bottom:15px;">Войдите или создайте профиль, чтобы публиковать записи и подписываться на авторов.</p>
                <form method="POST">
                    <input type="text" name="username" placeholder="Ваш логин" required>
                    <input type="password" name="password" placeholder="Пароль" required>
                    <div style="display:flex; gap:8px;">
                        <button type="submit" name="login" style="flex:1;">Войти</button>
                        <button type="submit" name="register" class="btn-green" style="flex:1;">Регистрация</button>
                    </div>
                </form>
            </div>
        <?php else: ?>
            <div class="card">
                <div style="display:flex; align-items:center; gap:12px; margin-bottom:12px;">
                    <div class="avatar" style="width:48px; height:48px; font-size:20px;">
                        <?= strtoupper(substr($current_username, 0, 1)) ?>
                    </div>
                    <div>
                        <div style="font-weight:700; font-size:16px;"><?= htmlspecialchars($current_username) ?></div>
                        <div style="font-size:12px; color:var(--success);">● В сети</div>
                    </div>
                </div>
                <div class="stats-grid">
                    <div class="stat-box">
                        <div class="stat-num"><?= $my_posts_count ?></div>
                        <div class="stat-label">Моих постов</div>
                    </div>
                    <div class="stat-box">
                        <div class="stat-num"><?= $my_subs_count ?></div>
                        <div class="stat-label">Подписок</div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Фильтры и поиск -->
        <div class="card">
            <h3>🔍 Навигация и теги</h3>
            <div style="display:flex; flex-direction:column; gap:8px; margin-bottom:16px;">
