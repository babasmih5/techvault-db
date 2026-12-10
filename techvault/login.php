<?php
require __DIR__ . '/inc.php';
if (!empty($_SESSION['user'])) go('index.php');
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $st = $pdo->prepare('SELECT * FROM UTILIZATORI WHERE username = ? AND activ = 1');
    $st->execute([trim($_POST['username'] ?? '')]);
    $u = $st->fetch();
    if ($u && ($_POST['parola'] ?? '') === $u['parola_hash']) {
        session_regenerate_id(true);
        $_SESSION['user'] = $u['username'];
        $_SESSION['rol'] = $u['rol'];
        go('index.php');
    }
    $err = 'Utilizator sau parola gresita.';
}
head('Autentificare');
if ($err) echo '<div class="msg err">' . h($err) . '</div>';
?>
<form method="post" class="f">
  <label>Utilizator</label><input name="username" required autofocus>
  <label>Parola</label><input type="password" name="parola" required>
  <button>Login</button>
</form>
<?php foot();
