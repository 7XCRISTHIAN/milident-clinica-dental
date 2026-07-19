<?php
declare(strict_types=1);

require __DIR__ . '/config.php';
requirePatient();

function patientShortDate(?string $value): string
{
    if (!$value) {
        return '-';
    }

    $time = strtotime($value);
    return $time ? date('d/m/Y', $time) : '-';
}

$servicios = [];
$pacienteActual = null;
$cuentasPaciente = [];
$comprobantesPaciente = [];
$diagnosticosPaciente = [];
$tratamientosPaciente = [];
$odontogramasPaciente = [];

try {
    $servicios = db()->query('SELECT idServicio, nombre, tipoServicio, precioBase FROM servicio_odontologico WHERE estado = 1 ORDER BY nombre')->fetchAll();
} catch (Throwable) {
}

try {
    $usuarioNombre = trim((string) ($_SESSION['usuario']['nombre'] ?? ''));
    $usuarioCorreo = trim((string) ($_SESSION['usuario']['correo'] ?? ''));
    $stmt = db()->prepare("SELECT * FROM paciente
        WHERE LOWER(CONCAT(nombres, ' ', apellidos)) LIKE LOWER(?)
            OR LOWER(nombres) = LOWER(?)
            OR nroDocumento = ?
        ORDER BY idPaciente DESC
        LIMIT 1");
    $stmt->execute(['%' . $usuarioNombre . '%', $usuarioNombre, $usuarioNombre]);
    $pacienteActual = $stmt->fetch() ?: null;

    if (!$pacienteActual && $usuarioCorreo !== '') {
        $correoUsuario = strstr($usuarioCorreo, '@', true) ?: $usuarioCorreo;
        $stmt->execute(['%' . $correoUsuario . '%', $correoUsuario, $correoUsuario]);
        $pacienteActual = $stmt->fetch() ?: null;
    }

    if (!$pacienteActual) {
        $pacienteActual = db()->query('SELECT * FROM paciente ORDER BY idPaciente DESC LIMIT 1')->fetch() ?: null;
    }

    if ($pacienteActual) {
        $pacienteId = (int) $pacienteActual['idPaciente'];
        $cuentas = db()->prepare('SELECT idCuenta, concepto, montoTotal, saldoPendiente, fechaRegistro, estadoDeuda FROM cuenta_por_cobrar WHERE idPaciente = ? ORDER BY fechaRegistro DESC, idCuenta DESC');
        $cuentas->execute([$pacienteId]);
        $cuentasPaciente = $cuentas->fetchAll();

        $comprobantes = db()->prepare("SELECT pg.idPago, pg.fechaPago, pg.montoPagado, pg.medioPago, c.concepto AS cuentaConcepto,
                cp.tipoComprobante, cp.serie, cp.numero, cp.fechaEmision, cp.concepto AS comprobanteConcepto, cp.montoTotal, cp.estadoComprobante
            FROM cuenta_por_cobrar c
            INNER JOIN pago pg ON pg.idCuenta = c.idCuenta
            LEFT JOIN comprobante_pago cp ON cp.idPago = pg.idPago
            WHERE c.idPaciente = ?
            ORDER BY pg.fechaPago DESC, pg.idPago DESC");
        $comprobantes->execute([$pacienteId]);
        $comprobantesPaciente = $comprobantes->fetchAll();

        $diagnosticos = db()->prepare('SELECT d.fechaDiagnostico, d.descripcion, d.observacion, d.estadoDiagnostico
            FROM historia_clinica h INNER JOIN diagnostico d ON d.idHistoria = h.idHistoria
            WHERE h.idPaciente = ? ORDER BY d.fechaDiagnostico DESC, d.idDiagnostico DESC');
        $diagnosticos->execute([$pacienteId]);
        $diagnosticosPaciente = $diagnosticos->fetchAll();

        $tratamientos = db()->prepare('SELECT t.nombreTratamiento, t.fechaInicio, t.fechaFinEstimada, t.estadoTratamiento, t.indicaciones
            FROM historia_clinica h INNER JOIN diagnostico d ON d.idHistoria = h.idHistoria INNER JOIN tratamiento t ON t.idDiagnostico = d.idDiagnostico
            WHERE h.idPaciente = ? ORDER BY t.fechaInicio DESC, t.idTratamiento DESC');
        $tratamientos->execute([$pacienteId]);
        $tratamientosPaciente = $tratamientos->fetchAll();

        $odontogramas = db()->prepare('SELECT fechaRegistro, tipoDenticion, piezasAfectadas, estadoPiezasDentales, observaciones, estadoOdontograma
            FROM historia_clinica h INNER JOIN odontograma o ON o.idHistoria = h.idHistoria
            WHERE h.idPaciente = ? ORDER BY o.fechaRegistro DESC, o.idOdontograma DESC');
        $odontogramas->execute([$pacienteId]);
        $odontogramasPaciente = $odontogramas->fetchAll();
    }
} catch (Throwable) {
}

$serviceCopy = [
    'Consulta odontologica' => 'Evaluacion inicial, diagnostico y plan de tratamiento personalizado.',
    'Limpieza dental' => 'Profilaxis profesional para retirar placa, sarro y prevenir enfermedades bucales.',
    'Curacion dental' => 'Restauracion de piezas afectadas por caries con acabado natural.',
    'Extraccion dental' => 'Procedimiento seguro para piezas comprometidas o retenidas.',
    'Ortodoncia / Brackets' => 'Correccion de posicion dental para mejorar funcion y estetica.',
];

$serviceIcons = [
    'Consulta odontologica' => 'M10 4h4v4h4v4h-4v4h-4v-4H6V8h4V4Zm11 3.5c0 7.5-4.4 13.6-9 15.5-4.6-1.9-9-8-9-15.5C3 4.5 5 2.5 7.6 2.5c1.5 0 2.8.7 4.4 2 1.6-1.3 2.9-2 4.4-2C19 2.5 21 4.5 21 7.5Z',
    'Limpieza dental' => 'M7 3h10l-1 6.5c-.5 3.2-2 5.9-4 7.9-2-2-3.5-4.7-4-7.9L7 3Zm-3 16h16v2H4v-2Zm3.5-8h9',
    'Curacion dental' => 'M12 2c2 2 4 3 6 3 1 7-1 13-6 17C7 18 5 12 6 5c2 0 4-1 6-3Zm-3 9h6m-3-3v6',
    'Extraccion dental' => 'M8 3c1.7 0 2.8 1 4 2 1.2-1 2.3-2 4-2 2.7 0 4 2.3 3.4 5.5L18 15l-3 6-3-5-3 5-3-6-1.4-6.5C4 5.3 5.3 3 8 3Zm2 7h4',
    'Ortodoncia / Brackets' => 'M4 8h16v7H4V8Zm3 0v7m5-7v7m5-7v7M6 18h12M6 5h12',
];

$patientToothPositions = [
    '18' => ['x' => 23, 'y' => 46], '17' => ['x' => 21, 'y' => 38], '16' => ['x' => 21, 'y' => 32], '15' => ['x' => 22, 'y' => 27],
    '14' => ['x' => 25, 'y' => 22], '13' => ['x' => 31, 'y' => 17], '12' => ['x' => 40, 'y' => 13], '11' => ['x' => 49, 'y' => 12],
    '21' => ['x' => 55, 'y' => 12], '22' => ['x' => 64, 'y' => 13], '23' => ['x' => 72, 'y' => 17], '24' => ['x' => 78, 'y' => 22],
    '25' => ['x' => 81, 'y' => 27], '26' => ['x' => 81, 'y' => 33], '27' => ['x' => 80, 'y' => 39], '28' => ['x' => 78, 'y' => 46],
    '48' => ['x' => 22, 'y' => 60], '47' => ['x' => 22, 'y' => 68], '46' => ['x' => 25, 'y' => 75], '45' => ['x' => 29, 'y' => 82],
    '44' => ['x' => 35, 'y' => 88], '43' => ['x' => 43, 'y' => 91], '42' => ['x' => 49, 'y' => 93], '41' => ['x' => 53, 'y' => 93],
    '31' => ['x' => 57, 'y' => 93], '32' => ['x' => 62, 'y' => 93], '33' => ['x' => 70, 'y' => 91], '34' => ['x' => 76, 'y' => 86],
    '35' => ['x' => 80, 'y' => 80], '36' => ['x' => 84, 'y' => 73], '37' => ['x' => 84, 'y' => 66], '38' => ['x' => 82, 'y' => 60],
];
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Milident - Portal paciente</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@500;600;700;800;900&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="patient-app patient-landing-app">
    <main class="patient-site">
        <header class="patient-nav">
            <a class="patient-brand" href="#inicio">
                <img src="assets/img/logo-milident.jpeg" alt="Milident">
                <span>Milident</span>
            </a>
            <input class="patient-menu-toggle" type="checkbox" id="patient-menu-toggle" aria-label="Abrir menu">
            <label class="patient-menu-button" for="patient-menu-toggle" aria-label="Abrir menu">
                <span></span>
                <span></span>
                <span></span>
            </label>
            <nav class="patient-nav-links">
                <a href="#estado-cuenta">Estado de cuenta</a>
                <a href="#historial-clinico">Historial clinico</a>
                <a class="patient-nav-cta" href="#reservar-cita">Reservar cita</a>
                <a href="logout.php">Salir</a>
            </nav>
        </header>

        <?php if (isset($_GET['ok'])): ?>
            <div class="patient-notice">Tu solicitud de cita fue registrada. Recepcion la revisara y podra confirmarla.</div>
        <?php endif; ?>

        <section class="patient-home patient-landing-panel" id="inicio">
            <div class="patient-home-copy">
                <span class="patient-kicker">Clinica odontologica en Chiclayo</span>
                <h1>Cuidamos tu sonrisa con atencion cercana y profesional.</h1>
                <p>En Milident brindamos tratamientos dentales integrales con ambientes comodos, horarios flexibles y seguimiento personalizado para cada paciente.</p>
                <div class="patient-hero-actions">
                    <a class="patient-primary" href="#reservar-cita">Reservar una cita</a>
                    <a class="patient-secondary" href="#servicios">Ver servicios</a>
                </div>
                <div class="patient-trust-row">
                    <span>Atencion integral</span>
                    <span>Pagos flexibles</span>
                    <span>Equipo especializado</span>
                </div>
            </div>
            <figure class="patient-home-photo">
                <img src="assets/img/loginportadaladoderecho.jpg" alt="Atencion odontologica Milident">
            </figure>
        </section>

        <section class="patient-benefits patient-landing-panel" aria-label="Beneficios de Milident">
            <article><strong>Cerca de ti</strong><span>Atencion en Chiclayo con trato amable.</span></article>
            <article><strong>Ambiente seguro</strong><span>Protocolos de higiene y equipos adecuados.</span></article>
            <article><strong>Planes claros</strong><span>Te explicamos costos, tiempos y alternativas.</span></article>
        </section>

        <section class="patient-section patient-account-section patient-tab-section" id="estado-cuenta">
            <div class="patient-section-head patient-inline-head">
                <div>
                    <span>Mi estado de cuenta</span>
                    <h2>Pagos, saldos y comprobantes.</h2>
                </div>
                <?php if ($pacienteActual): ?><p><?= e($pacienteActual['nombres'] . ' ' . $pacienteActual['apellidos']) ?> · <?= e($pacienteActual['tipoDocumento'] . ' ' . $pacienteActual['nroDocumento']) ?></p><?php endif; ?>
            </div>
            <div class="patient-portal-grid">
                <article class="patient-portal-card">
                    <h3>Estado de cuenta personal</h3>
                    <div class="patient-table-wrap">
                        <table class="patient-data-table"><thead><tr><th>Fecha</th><th>Concepto</th><th>Total</th><th>Saldo</th><th>Estado</th></tr></thead><tbody>
                            <?php foreach ($cuentasPaciente as $cuenta): ?>
                                <tr><td><?= e(date('d/m/Y', strtotime((string) $cuenta['fechaRegistro']))) ?></td><td><?= e($cuenta['concepto']) ?></td><td>S/ <?= number_format((float) $cuenta['montoTotal'], 2) ?></td><td>S/ <?= number_format((float) $cuenta['saldoPendiente'], 2) ?></td><td><span><?= e($cuenta['estadoDeuda']) ?></span></td></tr>
                            <?php endforeach; ?>
                            <?php if (!$cuentasPaciente): ?><tr><td colspan="5">No tienes cuentas registradas.</td></tr><?php endif; ?>
                        </tbody></table>
                    </div>
                </article>
                <article class="patient-portal-card">
                    <h3>Consultar comprobantes de pago</h3>
                    <div class="patient-table-wrap">
                        <table class="patient-data-table"><thead><tr><th>Fecha</th><th>Comprobante</th><th>Concepto</th><th>Monto</th><th>Accion</th></tr></thead><tbody>
                            <?php foreach ($comprobantesPaciente as $comprobante): ?>
                                <?php $codigo = trim((string) (($comprobante['serie'] ?? '') . '-' . ($comprobante['numero'] ?? '')), '-'); ?>
                                <tr><td><?= e(date('d/m/Y', strtotime((string) $comprobante['fechaPago']))) ?></td><td><?= e(($comprobante['tipoComprobante'] ?: 'Comprobante') . ($codigo !== '' ? ' ' . $codigo : '')) ?></td><td><?= e($comprobante['comprobanteConcepto'] ?: $comprobante['cuentaConcepto']) ?></td><td>S/ <?= number_format((float) $comprobante['montoPagado'], 2) ?></td><td><button class="patient-print-receipt" type="button" data-ticket="<?= e($codigo !== '' ? $codigo : str_pad((string) $comprobante['idPago'], 7, '0', STR_PAD_LEFT)) ?>" data-fecha="<?= e(date('d/m/Y', strtotime((string) $comprobante['fechaPago']))) ?>" data-hora="<?= e(date('h:i A', strtotime((string) $comprobante['fechaPago']))) ?>" data-paciente="<?= e(($pacienteActual['nombres'] ?? '') . ' ' . ($pacienteActual['apellidos'] ?? '')) ?>" data-concepto="<?= e($comprobante['comprobanteConcepto'] ?: $comprobante['cuentaConcepto']) ?>" data-monto="<?= number_format((float) $comprobante['montoPagado'], 2) ?>" data-medio="<?= e($comprobante['medioPago']) ?>">Descargar</button></td></tr>
                            <?php endforeach; ?>
                            <?php if (!$comprobantesPaciente): ?><tr><td colspan="5">No tienes comprobantes registrados.</td></tr><?php endif; ?>
                        </tbody></table>
                    </div>
                </article>
            </div>
        </section>

        <section class="patient-section patient-clinical-section patient-tab-section" id="historial-clinico">
            <div class="patient-section-head">
                <span>Mi historial clinico</span>
                <h2>Diagnosticos, tratamientos y odontograma registrados por tu odontologo.</h2>
                <p>Esta informacion es solo de consulta y corresponde al historial clinico registrado en Milident.</p>
            </div>
            <div class="patient-history-grid">
                <article class="patient-portal-card"><h3>Diagnosticos</h3><?php foreach ($diagnosticosPaciente as $diagnostico): ?><div class="patient-clinical-item"><strong><?= e(patientShortDate($diagnostico['fechaDiagnostico'] ?? null)) ?> · <?= e($diagnostico['estadoDiagnostico']) ?></strong><p><?= e($diagnostico['descripcion']) ?></p><small><?= e($diagnostico['observacion'] ?: 'Sin observacion') ?></small></div><?php endforeach; ?><?php if (!$diagnosticosPaciente): ?><p>No hay diagnosticos registrados.</p><?php endif; ?></article>
                <article class="patient-portal-card"><h3>Tratamientos</h3><?php foreach ($tratamientosPaciente as $tratamiento): ?><div class="patient-clinical-item"><strong><?= e($tratamiento['nombreTratamiento']) ?> · <?= e($tratamiento['estadoTratamiento']) ?></strong><p>Inicio: <?= e(patientShortDate($tratamiento['fechaInicio'] ?? null)) ?><?= $tratamiento['fechaFinEstimada'] ? ' · Fin estimado: ' . e(patientShortDate($tratamiento['fechaFinEstimada'])) : '' ?></p><small><?= e($tratamiento['indicaciones'] ?: 'Sin indicaciones') ?></small></div><?php endforeach; ?><?php if (!$tratamientosPaciente): ?><p>No hay tratamientos registrados.</p><?php endif; ?></article>
                <article class="patient-portal-card patient-odontogram-card"><h3>Odontograma</h3><?php foreach ($odontogramasPaciente as $odontograma): ?><?php $piezasMarcadas = preg_split('/\s*,\s*/', (string) ($odontograma['piezasAfectadas'] ?? ''), -1, PREG_SPLIT_NO_EMPTY); ?><div class="patient-clinical-item"><strong><?= e(patientShortDate($odontograma['fechaRegistro'] ?? null)) ?> · <?= e($odontograma['tipoDenticion']) ?></strong><div class="patient-odontogram-view"><img src="assets/img/odontogramanuevo.jpg" alt="Odontograma registrado"><?php foreach ($piezasMarcadas as $piezaMarcada): ?><?php $posicionPieza = $patientToothPositions[$piezaMarcada] ?? null; ?><?php if ($posicionPieza): ?><span class="patient-tooth-mark" style="--tooth-x: <?= (float) $posicionPieza['x'] ?>%; --tooth-y: <?= (float) $posicionPieza['y'] ?>%;" title="Pieza <?= e($piezaMarcada) ?>"></span><?php endif; ?><?php endforeach; ?></div><p>Piezas: <?= e($odontograma['piezasAfectadas'] ?: '-') ?></p><small><?= e($odontograma['estadoPiezasDentales'] ?: 'Sin lesiones detalladas') ?></small><small><?= e($odontograma['observaciones'] ?: '') ?></small></div><?php endforeach; ?><?php if (!$odontogramasPaciente): ?><p>No hay odontograma registrado.</p><?php endif; ?></article>
            </div>
        </section>

        <section class="patient-section" id="servicios">
            <div class="patient-section-head">
                <span>Nuestros servicios</span>
                <h2>Tratamientos para cuidar, restaurar y mejorar tu sonrisa.</h2>
                <p>Elige el servicio que necesitas y registra una solicitud. Recepcion revisara disponibilidad y te contactara.</p>
            </div>
            <div class="patient-service-grid">
                <?php foreach ($servicios as $servicio): ?>
                    <article class="patient-service-card">
                        <div class="service-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" role="img"><path d="<?= e($serviceIcons[$servicio['nombre']] ?? $serviceIcons['Consulta odontologica']) ?>"></path></svg>
                        </div>
                        <h3><?= e($servicio['nombre']) ?></h3>
                        <p><?= e($serviceCopy[$servicio['nombre']] ?? 'Servicio odontologico realizado por nuestro equipo profesional.') ?></p>
                        <div class="service-meta">
                            <span><?= e($servicio['tipoServicio']) ?></span>
                            <strong>S/ <?= number_format((float) $servicio['precioBase'], 2) ?></strong>
                        </div>
                        <a class="service-more" href="#reservar-cita">Reservar este servicio</a>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="patient-location" id="ubicacion">
            <div>
                <span class="patient-kicker">Ubicacion y horario</span>
                <h2>Visitanos en Chiclayo</h2>
                <p>Av. Luis Gonzales 1380-B, Chiclayo 14001.</p>
                <p>Lunes a viernes de 9:00 a.m. a 8:00 p.m. y sabados de 9:00 a.m. a 6:00 p.m.</p>
            </div>
            <div class="patient-map-card">
                <strong>Milident</strong>
                <span>Clinica odontologica integral</span>
                <a href="#reservar-cita">Solicitar cita ahora</a>
            </div>
            <figure class="patient-local-photo patient-local-photo-b">
                <img src="assets/img/Gemini_Generated_Image_ (1).png" alt="Local de la clinica Milident">
            </figure>
        </section>
    </main>

    <div class="patient-modal" id="reservar-cita">
        <a class="patient-modal-backdrop" href="#inicio" aria-label="Cerrar reserva"></a>
        <section class="patient-modal-card" role="dialog" aria-modal="true" aria-labelledby="reserva-titulo">
            <a class="patient-modal-close" href="#inicio" aria-label="Cerrar">x</a>
            <span class="patient-kicker">Solicitud de cita</span>
            <h2 id="reserva-titulo">Completa tus datos para reservar</h2>
            <p>Estos datos se registraran como una cita solicitada y apareceran en el panel de recepcion.</p>

            <form method="post" action="reservar.php" class="patient-booking-form">
                <label>Nombres
                    <input name="nombre" required placeholder="Ej. Daniel" value="<?= e($_SESSION['usuario']['nombre']) ?>">
                </label>
                <label>Apellidos
                    <input name="apellidos" required placeholder="Ej. Perez Ramos">
                </label>
                <label>DNI
                    <input name="dni" required inputmode="numeric" minlength="8" maxlength="12" placeholder="Ingrese su DNI">
                </label>
                <label>Telefono
                    <input name="telefono" required inputmode="tel" placeholder="Ej. 987654321">
                </label>
                <label>Servicio
                    <select name="servicio_id" required>
                        <option value="">Seleccione un servicio</option>
                        <?php foreach ($servicios as $servicio): ?>
                            <option value="<?= (int) $servicio['idServicio'] ?>"><?= e($servicio['nombre']) ?> - S/ <?= number_format((float) $servicio['precioBase'], 2) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Fecha preferida
                    <input type="date" name="fecha" required min="<?= date('Y-m-d') ?>">
                </label>
                <label>Hora preferida
                    <input type="time" name="hora" required min="09:00" max="20:00">
                </label>
                <label class="booking-wide">Motivo de consulta
                    <textarea name="motivo" rows="4" placeholder="Describe brevemente tu consulta o molestia"></textarea>
                </label>
                <button type="submit" class="booking-submit">Registrar solicitud de cita</button>
            </form>
        </section>
    </div>
    <script>
        document.addEventListener('click', function (event) {
            const button = event.target.closest('.patient-print-receipt');
            if (!button) return;
            const ticket = button.dataset;
            const popup = window.open('', '_blank', 'width=420,height=720');
            if (!popup) return;
            popup.document.write(`<!doctype html>
                <html lang="es"><head><meta charset="utf-8"><title>Comprobante ${ticket.ticket}</title>
                <style>body{font-family:Arial,sans-serif;margin:0;color:#111}.ticket{box-sizing:border-box;padding:20px 18px;width:300px}h1{text-align:center;margin:0;font-size:24px}.center{text-align:center}.muted{color:#555}hr{border:0;border-top:1px solid #111;margin:18px 0}p{font-size:14px;margin:10px 0}table{border-collapse:collapse;font-size:14px;width:100%}th{border-bottom:1px solid #111;text-align:left}td{padding:4px 0}td:last-child,th:last-child{text-align:right}.total{border-top:1px solid #111;font-weight:700}.thanks{text-align:center;margin-top:36px}@media print{body{margin:0}.ticket{width:80mm}}</style>
                </head><body><section class="ticket"><h1>MiliDent</h1><p class="center muted">Comprobante: ${ticket.ticket}<br>Tel: 921268372</p><hr><p>Fecha: ${ticket.fecha} Hora: ${ticket.hora}</p><p>Cliente: ${ticket.paciente}</p><table><thead><tr><th>Cant</th><th>Item</th><th>Precio</th></tr></thead><tbody><tr><td>1</td><td>${ticket.concepto}</td><td>S/ ${ticket.monto}</td></tr></tbody><tfoot><tr class="total"><td colspan="2">Total pagado:</td><td>S/ ${ticket.monto}</td></tr></tfoot></table><p>Tipo de pago: ${ticket.medio}</p><p class="thanks">Gracias</p></section><script>window.addEventListener('load',function(){window.print();});<\/script></body></html>`);
            popup.document.close();
        });
    </script>
</body>
</html>
