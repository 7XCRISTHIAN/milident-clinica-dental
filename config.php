<?php
declare(strict_types=1);

session_start();

const DB_HOST = 'localhost';
const DB_NAME = 'milident';
const DB_USER = 'root';
const DB_PASS = '';

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    seedDefaultAccess($pdo);
    seedMissingRoleUsers($pdo);
    migrateAppointmentNoteColumn($pdo);
    migrateClinicalHistoryColumns($pdo);
    migratePaymentNoteColumn($pdo);
    migrateSupplyCategoryTable($pdo);
    migratePaymentSchedulePeriodicityColumn($pdo);
    reconcilePaymentPlanTotals($pdo);
    syncStandardServices($pdo);
    seedDemoClinicData($pdo);
    seedWeeklyRequestedAppointments($pdo);
    seedOdontologistAppointments($pdo);

    return $pdo;
}

function migrateSupplyCategoryTable(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS categoria_insumo (
        idCategoriaInsumo INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(120) NOT NULL UNIQUE,
        estado TINYINT(1) NOT NULL DEFAULT 1
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $categories = $pdo->query("SELECT DISTINCT categoria FROM insumo WHERE categoria <> ''")->fetchAll();
    $insert = $pdo->prepare('INSERT IGNORE INTO categoria_insumo (nombre, estado) VALUES (?, 1)');
    foreach ($categories as $category) {
        $insert->execute([(string) $category['categoria']]);
    }
}

function seedMissingRoleUsers(PDO $pdo): void
{
    $users = [
        ['odontologo', 'odontologo123', 'Odontologo', 'odontologo@milident.com'],
        ['asistente', 'asistente123', 'Asistente Dental', 'asistente@milident.com'],
        ['gerencia', 'gerencia123', 'Gerencia General', 'gerencia@milident.com'],
    ];

    $check = $pdo->prepare('SELECT COUNT(*) FROM usuario WHERE username = ? OR correo = ?');
    $insert = $pdo->prepare('INSERT INTO usuario (username, password, tipoUsuario, correo, estado, fechaCreacion) VALUES (?, ?, ?, ?, 1, NOW())');

    foreach ($users as [$username, $password, $role, $email]) {
        $check->execute([$username, $email]);
        if ((int) $check->fetchColumn() === 0) {
            $insert->execute([$username, password_hash($password, PASSWORD_DEFAULT), $role, $email]);
        }
    }

    $odontologoId = (int) $pdo->query("SELECT idUsuario FROM usuario WHERE username = 'odontologo' OR correo = 'odontologo@milident.com' LIMIT 1")->fetchColumn();
    if ($odontologoId > 0) {
        $exists = $pdo->prepare('SELECT COUNT(*) FROM personal_clinica WHERE idUsuario = ?');
        $exists->execute([$odontologoId]);
        if ((int) $exists->fetchColumn() === 0) {
            $personal = $pdo->prepare("INSERT INTO personal_clinica (idUsuario, nombres, apellidos, tipoDocumento, nroDocumento, cargo, telefono, correo, estado)
                VALUES (?, 'Doctor', 'Milident', 'DNI', '00000000', 'Odontologo', '900000000', 'odontologo@milident.com', 1)");
            $personal->execute([$odontologoId]);
        }
    }
}

function syncStandardServices(PDO $pdo): void
{
    $services = [
        ['Consulta odontologica', 'Consulta', 40.00],
        ['Limpieza dental', 'Preventivo', 80.00],
        ['Curacion dental', 'Restaurativo', 60.00],
        ['Extraccion dental', 'Cirugia', 100.00],
        ['Ortodoncia / Brackets', 'Especialidad', 2400.00],
    ];

    $find = $pdo->prepare('SELECT idServicio FROM servicio_odontologico WHERE nombre = ? LIMIT 1');
    $insert = $pdo->prepare('INSERT INTO servicio_odontologico (nombre, tipoServicio, precioBase, estado) VALUES (?, ?, ?, 1)');
    $update = $pdo->prepare('UPDATE servicio_odontologico SET tipoServicio = ?, precioBase = ?, estado = 1 WHERE idServicio = ?');

    foreach ($services as [$name, $type, $price]) {
        $find->execute([$name]);
        $id = (int) ($find->fetchColumn() ?: 0);
        if ($id > 0) {
            $update->execute([$type, $price, $id]);
        } else {
            $insert->execute([$name, $type, $price]);
        }
    }

    $pdo->exec("UPDATE servicio_odontologico SET estado = 0 WHERE nombre IN ('Evaluacion odontologica', 'Ortodoncia')");
}

function migratePaymentNoteColumn(PDO $pdo): void
{
    $stmt = $pdo->query("SHOW COLUMNS FROM pago LIKE 'notaAdministrativa'");
    if (!$stmt->fetch()) {
        $pdo->exec('ALTER TABLE pago ADD notaAdministrativa TEXT NULL');
    }
}

function migratePaymentSchedulePeriodicityColumn(PDO $pdo): void
{
    $stmt = $pdo->query("SHOW COLUMNS FROM programacion_seguimiento_pago LIKE 'periodicidad'");
    if ($stmt->fetch()) {
        $pdo->exec('ALTER TABLE programacion_seguimiento_pago DROP COLUMN periodicidad');
    }
}

function reconcilePaymentPlanTotals(PDO $pdo): void
{
    $pdo->exec("UPDATE cuenta_por_cobrar c
        INNER JOIN programacion_seguimiento_pago sp ON sp.idCuenta = c.idCuenta
        LEFT JOIN (
            SELECT idCuenta, SUM(montoPagado) AS totalPagado
            FROM pago
            GROUP BY idCuenta
        ) pg ON pg.idCuenta = c.idCuenta
        SET c.montoTotal = c.saldoPendiente + COALESCE(pg.totalPagado, 0)");
}

function migrateClinicalHistoryColumns(PDO $pdo): void
{
    $columns = [
        'motivoConsulta' => 'TEXT NULL',
        'enfermedadActual' => 'TEXT NULL',
        'tiempoEnfermedad' => 'VARCHAR(120) NULL',
        'signosSintomas' => 'TEXT NULL',
        'relatoCronologico' => 'TEXT NULL',
        'funcionesBiologicas' => 'TEXT NULL',
        'antecedentesFamiliares' => 'TEXT NULL',
        'antecedentesPersonales' => 'TEXT NULL',
    ];

    foreach ($columns as $name => $definition) {
        $stmt = $pdo->query("SHOW COLUMNS FROM historia_clinica LIKE '$name'");
        if (!$stmt->fetch()) {
            $pdo->exec("ALTER TABLE historia_clinica ADD $name $definition");
        }
    }
}

function migrateAppointmentNoteColumn(PDO $pdo): void
{
    $stmt = $pdo->query("SHOW COLUMNS FROM cita LIKE 'observaciones'");
    if ($stmt->fetch()) {
        $pdo->exec('ALTER TABLE cita CHANGE observaciones notaCita TEXT NULL');
    }
}

function seedDefaultAccess(PDO $pdo): void
{
    $insert = $pdo->prepare('INSERT INTO usuario (username, password, tipoUsuario, correo, estado, fechaCreacion) VALUES (?, ?, ?, ?, ?, NOW())');

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM usuario WHERE correo = ? OR username = ?');
    $stmt->execute(['recepcionista@milident.com', 'recepcionista']);
    if ((int) $stmt->fetchColumn() === 0) {
        $insert->execute(['recepcionista', password_hash('recepcionista123', PASSWORD_DEFAULT), 'Recepcionista', 'recepcionista@milident.com', 1]);
    }

    $stmt->execute(['paciente@milident.com', 'paciente']);
    if ((int) $stmt->fetchColumn() === 0) {
        $insert->execute(['paciente', password_hash('paciente123', PASSWORD_DEFAULT), 'Paciente', 'paciente@milident.com', 1]);
    }
}

function seedDemoClinicData(PDO $pdo): void
{
    $stmt = $pdo->query('SELECT COUNT(*) FROM servicio_odontologico');
    if ((int) $stmt->fetchColumn() === 0) {
        $insert = $pdo->prepare('INSERT INTO servicio_odontologico (nombre, tipoServicio, precioBase, estado) VALUES (?, ?, ?, 1)');
        $insert->execute(['Limpieza dental', 'Preventivo', 60.00]);
        $insert->execute(['Evaluacion odontologica', 'Consulta', 40.00]);
        $insert->execute(['Ortodoncia', 'Especialidad', 120.00]);
    }

    $stmt = $pdo->query('SELECT COUNT(*) FROM paciente');
    if ((int) $stmt->fetchColumn() === 0) {
        $insert = $pdo->prepare("INSERT INTO paciente (tipoDocumento, nroDocumento, nombres, apellidos, fechaNacimiento, sexo, telefono, direccion, estado)
            VALUES ('DNI', ?, ?, ?, ?, ?, ?, ?, 1)");
        $insert->execute(['70112233', 'Karen', 'Prueba', '1999-05-18', 'Femenino', '987654321', 'Ferrenafe']);
        $insert->execute(['70998877', 'Romeo', 'Prueba', '1996-03-22', 'Masculino', '976543210', 'Chiclayo']);
        $insert->execute(['71887766', 'Julieta', 'Prueba', '2001-09-10', 'Femenino', '965432109', 'Lambayeque']);
    }

    $stmt = $pdo->query('SELECT COUNT(*) FROM personal_clinica');
    if ((int) $stmt->fetchColumn() === 0) {
        $usuarioId = (int) $pdo->query("SELECT idUsuario FROM usuario WHERE tipoUsuario <> 'Paciente' ORDER BY idUsuario LIMIT 1")->fetchColumn();
        if ($usuarioId > 0) {
            $insert = $pdo->prepare("INSERT INTO personal_clinica (idUsuario, nombres, apellidos, tipoDocumento, nroDocumento, cargo, telefono, correo, estado)
                VALUES (?, 'Milagros', 'Salazar Espinola', 'DNI', '44556677', 'Recepcionista', '969612563', 'recepcionista@milident.com', 1)");
            $insert->execute([$usuarioId]);
        }
    }

    $stmt = $pdo->query('SELECT COUNT(*) FROM cita');
    if ((int) $stmt->fetchColumn() === 0) {
        $pacientes = $pdo->query('SELECT idPaciente FROM paciente ORDER BY idPaciente LIMIT 3')->fetchAll();
        $servicios = $pdo->query('SELECT idServicio FROM servicio_odontologico ORDER BY idServicio LIMIT 3')->fetchAll();

        if (count($pacientes) >= 3 && count($servicios) >= 1) {
            $insert = $pdo->prepare("INSERT INTO cita (idPaciente, idServicio, idPersonal, fechaCita, horaInicio, horaFin, estadoCita, tipoCita, notaCita)
                VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?)");
            $insert->execute([(int) $pacientes[0]['idPaciente'], (int) $servicios[0]['idServicio'], date('Y-m-d'), '09:00:00', '10:00:00', 'Solicitada', 'Primera consulta', 'Dolor dental y revision inicial.']);
            $insert->execute([(int) $pacientes[1]['idPaciente'], (int) ($servicios[1]['idServicio'] ?? $servicios[0]['idServicio']), date('Y-m-d', strtotime('+1 day')), '11:00:00', '12:00:00', 'Solicitada', 'Control', 'Solicita horario por la manana.']);
            $insert->execute([(int) $pacientes[2]['idPaciente'], (int) ($servicios[2]['idServicio'] ?? $servicios[0]['idServicio']), date('Y-m-d', strtotime('+2 day')), '14:00:00', '15:00:00', 'Confirmada', 'Seguimiento', 'Cita de seguimiento de tratamiento.']);
        }
    }
}

function seedWeeklyRequestedAppointments(PDO $pdo): void
{
    $stmt = $pdo->query("SELECT COUNT(*) FROM cita WHERE notaCita LIKE 'Simulacion semanal:%'");
    if ((int) $stmt->fetchColumn() > 0) {
        return;
    }

    $pacientes = $pdo->query('SELECT idPaciente FROM paciente WHERE estado = 1 ORDER BY idPaciente LIMIT 3')->fetchAll();
    $servicios = $pdo->query("SELECT idServicio, nombre FROM servicio_odontologico WHERE estado = 1 AND nombre IN ('Consulta odontologica', 'Limpieza dental', 'Curacion dental', 'Extraccion dental', 'Ortodoncia / Brackets') ORDER BY FIELD(nombre, 'Consulta odontologica', 'Limpieza dental', 'Curacion dental', 'Extraccion dental', 'Ortodoncia / Brackets')")->fetchAll();
    if (!$pacientes || !$servicios) {
        return;
    }

    $insert = $pdo->prepare("INSERT INTO cita (idPaciente, idServicio, idPersonal, fechaCita, horaInicio, horaFin, estadoCita, tipoCita, notaCita)
        VALUES (?, ?, NULL, ?, ?, ?, 'Solicitada', 'Regular', ?)");
    $requests = [
        [0, 0, '+0 day', '09:30:00', '10:00:00', 'Simulacion semanal: consulta inicial.'],
        [1, 1, '+1 day', '10:00:00', '11:00:00', 'Simulacion semanal: limpieza dental.'],
        [2, 2, '+2 day', '15:00:00', '15:30:00', 'Simulacion semanal: curacion dental.'],
        [0, 3, '+3 day', '11:30:00', '12:00:00', 'Simulacion semanal: extraccion dental.'],
        [1, 4, '+4 day', '16:00:00', '16:30:00', 'Simulacion semanal: ortodoncia brackets.'],
    ];

    foreach ($requests as [$patientIndex, $serviceIndex, $dateOffset, $start, $end, $note]) {
        $patient = $pacientes[$patientIndex % count($pacientes)];
        $service = $servicios[$serviceIndex % count($servicios)];
        $insert->execute([(int) $patient['idPaciente'], (int) $service['idServicio'], date('Y-m-d', strtotime($dateOffset)), $start, $end, $note]);
    }
}

function seedOdontologistAppointments(PDO $pdo): void
{
    $personalId = (int) $pdo->query("SELECT pc.idPersonal
        FROM personal_clinica pc
        INNER JOIN usuario u ON u.idUsuario = pc.idUsuario
        WHERE u.tipoUsuario = 'Odontologo'
        ORDER BY pc.idPersonal
        LIMIT 1")->fetchColumn();

    if ($personalId === 0) {
        return;
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM cita WHERE idPersonal = ? AND estadoCita IN ('Confirmada', 'Reprogramada')");
    $stmt->execute([$personalId]);
    if ((int) $stmt->fetchColumn() > 0) {
        return;
    }

    $pacientes = $pdo->query('SELECT idPaciente FROM paciente WHERE estado = 1 ORDER BY idPaciente LIMIT 3')->fetchAll();
    $servicios = $pdo->query("SELECT idServicio, nombre FROM servicio_odontologico WHERE estado = 1 ORDER BY FIELD(nombre, 'Consulta odontologica', 'Limpieza dental', 'Curacion dental', 'Extraccion dental', 'Ortodoncia / Brackets'), nombre LIMIT 4")->fetchAll();
    if (!$pacientes || !$servicios) {
        return;
    }

    $insert = $pdo->prepare("INSERT INTO cita (idPaciente, idServicio, idPersonal, fechaCita, horaInicio, horaFin, estadoCita, tipoCita, notaCita)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $appointments = [
        [0, 0, '+1 day', '09:00:00', '10:00:00', 'Confirmada', 'Regular', 'Evaluacion y diagnostico inicial.'],
        [1, 1, '+1 day', '11:00:00', '12:00:00', 'Confirmada', 'Control', 'Control de evolucion del tratamiento.'],
        [2, 2, '+2 day', '15:00:00', '16:00:00', 'Reprogramada', 'Regular', 'Paciente solicito ajuste de horario.'],
    ];

    foreach ($appointments as [$patientIndex, $serviceIndex, $dateOffset, $start, $end, $status, $type, $note]) {
        $insert->execute([
            (int) $pacientes[$patientIndex % count($pacientes)]['idPaciente'],
            (int) $servicios[$serviceIndex % count($servicios)]['idServicio'],
            $personalId,
            date('Y-m-d', strtotime($dateOffset)),
            $start,
            $end,
            $status,
            $type,
            $note,
        ]);
    }
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function isAdmin(): bool
{
    return isset($_SESSION['usuario']);
}

function requireAdmin(): void
{
    if (!isAdmin()) {
        redirect('/clinica_dental/login.php');
    }

    if ($_SESSION['usuario']['rol'] === 'Paciente') {
        redirect('/clinica_dental/paciente.php');
    }
}

function requirePatient(): void
{
    if (!isset($_SESSION['usuario']) || $_SESSION['usuario']['rol'] !== 'Paciente') {
        redirect('/clinica_dental/login.php');
    }
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
