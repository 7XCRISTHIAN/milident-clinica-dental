<?php
require __DIR__ . '/config.php';

$error = '';
$ok = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $correo = trim($_POST['correo'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $correo === '' || $password === '') {
        $error = 'Completa todos los campos.';
    } else {
        $stmt = db()->prepare('SELECT COUNT(*) FROM usuario WHERE username = ? OR correo = ?');
        $stmt->execute([$username, $correo]);

        if ((int) $stmt->fetchColumn() > 0) {
            $error = 'El usuario o correo ya existe.';
        } else {
            $insert = db()->prepare('INSERT INTO usuario (username, password, tipoUsuario, correo, estado, fechaCreacion) VALUES (?, ?, ?, ?, 1, NOW())');
            $insert->execute([$username, password_hash($password, PASSWORD_DEFAULT), 'Paciente', $correo]);
            $ok = 'Cuenta creada. Ahora puedes iniciar sesion.';
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registro - Milident</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@500;600;700;800;900&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="milident-login">
    <main class="login-stage">
        <section class="register-card">
            <img class="login-logo-img" src="assets/img/logo-milident.jpeg" alt="Milident">
            <h1>Crear cuenta de paciente</h1>
            <?php if ($error): ?><div class="login-error"><?= e($error) ?></div><?php endif; ?>
            <?php if ($ok): ?><div class="notice"><?= e($ok) ?></div><?php endif; ?>
            <form method="post" class="login-form-v2">
                <label>Usuario<input name="username" required placeholder="Ingrese su usuario"></label>
                <label>Correo<input type="email" name="correo" required placeholder="correo@ejemplo.com"></label>
                <label>Contrasena<input type="password" name="password" required placeholder="Ingrese su contrasena"></label>
                <button type="submit" class="login-submit">Registrarme</button>
                <p class="register-link">Ya tienes cuenta? <a href="login.php">Inicia sesion</a></p>
            </form>
        </section>
    </main>
</body>
</html>
