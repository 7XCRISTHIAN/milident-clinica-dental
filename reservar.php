<?php
require __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/clinica_dental/');
}

$nombre = trim($_POST['nombre'] ?? '');
$apellidos = trim($_POST['apellidos'] ?? '');
$dni = trim($_POST['dni'] ?? '');
$telefono = trim($_POST['telefono'] ?? '');
$servicioId = (int) ($_POST['servicio_id'] ?? 0);
$fecha = trim($_POST['fecha'] ?? '');
$hora = trim($_POST['hora'] ?? '');
$motivo = trim($_POST['motivo'] ?? '');

if ($nombre === '' || $dni === '' || $telefono === '' || $servicioId === 0 || $fecha === '' || $hora === '') {
    redirect(isset($_SESSION['usuario']) && $_SESSION['usuario']['rol'] === 'Paciente' ? '/clinica_dental/paciente.php#reservar-cita' : '/clinica_dental/#reservar');
}

$pdo = db();
$pdo->beginTransaction();

try {
    $stmt = $pdo->prepare('SELECT idPaciente FROM paciente WHERE nroDocumento = ?');
    $stmt->execute([$dni]);
    $paciente = $stmt->fetch();

    if ($paciente) {
        $pacienteId = (int) $paciente['idPaciente'];
        $update = $pdo->prepare('UPDATE paciente SET nombres = ?, apellidos = ?, telefono = ? WHERE idPaciente = ?');
        $update->execute([$nombre, $apellidos !== '' ? $apellidos : '-', $telefono, $pacienteId]);
    } else {
        $insert = $pdo->prepare("INSERT INTO paciente (tipoDocumento, nroDocumento, nombres, apellidos, fechaNacimiento, sexo, telefono, direccion, estado)
            VALUES ('DNI', ?, ?, ?, '2000-01-01', 'No especificado', ?, 'No registrada', 1)");
        $insert->execute([$dni, $nombre, $apellidos !== '' ? $apellidos : '-', $telefono]);
        $pacienteId = (int) $pdo->lastInsertId();
    }

    $horaFin = date('H:i:s', strtotime($hora . ' +1 hour'));
    $insert = $pdo->prepare("INSERT INTO cita (idPaciente, idServicio, fechaCita, horaInicio, horaFin, estadoCita, tipoCita, notaCita)
        VALUES (?, ?, ?, ?, ?, 'Solicitada', 'Primera consulta', ?)");
    $insert->execute([$pacienteId, $servicioId, $fecha, $hora, $horaFin, $motivo ?: null]);

    $pdo->commit();
    redirect(isset($_SESSION['usuario']) && $_SESSION['usuario']['rol'] === 'Paciente' ? '/clinica_dental/paciente.php?ok=1' : '/clinica_dental/?ok=1');
} catch (Throwable $error) {
    $pdo->rollBack();
    throw $error;
}
