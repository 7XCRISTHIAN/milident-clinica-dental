<?php
require __DIR__ . '/config.php';

if (isset($_SESSION['usuario'])) {
    redirect($_SESSION['usuario']['rol'] === 'Paciente' ? '/clinica_dental/paciente.php' : '/clinica_dental/admin/');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuarioInput = trim($_POST['usuario'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = db()->prepare('SELECT * FROM usuario WHERE correo = ? OR username = ? LIMIT 1');
    $stmt->execute([$usuarioInput, $usuarioInput]);
    $usuario = $stmt->fetch();

    if ($usuario && (int) $usuario['estado'] === 1 && password_verify($password, $usuario['password'])) {
        db()->prepare('UPDATE usuario SET ultimoAcceso = NOW() WHERE idUsuario = ?')->execute([(int) $usuario['idUsuario']]);
        $_SESSION['usuario'] = [
            'id' => (int) $usuario['idUsuario'],
            'nombre' => $usuario['username'],
            'rol' => $usuario['tipoUsuario'],
            'correo' => $usuario['correo'],
        ];

        redirect($usuario['tipoUsuario'] === 'Paciente' ? '/clinica_dental/paciente.php' : '/clinica_dental/admin/');
    }

    $error = 'Usuario o contrasena incorrectos.';
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inicio de sesion - Milident</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@500;600;700;800;900&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="milident-login">
    <div class="login-ambient login-ambient-one"></div>
    <div class="login-ambient login-ambient-two"></div>
    <main class="login-stage">
        <section class="login-card-v2">
            <div class="login-form-panel">
                <img class="login-logo-img" src="assets/img/logo-milident.jpeg" alt="Milident">

                <?php if ($error): ?>
                    <div class="login-error"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" class="login-form-v2">
                    <label>Usuario
                        <input name="usuario" required placeholder="Ingrese su usuario o correo" autocomplete="username">
                    </label>
                    <label>Contrasena
                        <input type="password" name="password" required placeholder="Ingrese su contrasena" autocomplete="current-password">
                    </label>
                    <div class="login-options">
                        <label class="remember"><input type="checkbox"> Recordarme</label>
                        <a href="#">Olvidaste tu contrasena?</a>
                    </div>
                    <button type="submit" class="login-submit">Iniciar sesion</button>
                    <p class="register-link">No tienes una cuenta? <a href="registro.php">Registrate</a></p>
                </form>
            </div>
            <div class="login-photo-panel"></div>
        </section>
    </main>
</body>
</html>
