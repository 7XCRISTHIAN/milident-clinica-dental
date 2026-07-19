<?php
require __DIR__ . '/../config.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $citaId = (int) ($_POST['idCita'] ?? 0);
    $estadosPermitidos = ['Solicitada', 'Confirmada', 'Rechazada', 'Reprogramada', 'Cancelada', 'Asistio', 'No asistio'];

    if ($accion === 'cambiar_estado' && $citaId > 0) {
        $estado = $_POST['estadoCita'] ?? '';
        if (in_array($estado, $estadosPermitidos, true)) {
            $stmt = db()->prepare('UPDATE cita SET estadoCita = ? WHERE idCita = ?');
            $stmt->execute([$estado, $citaId]);
        }
    }

    if ($accion === 'registrar_cuenta' && $citaId > 0) {
        $pacienteId = (int) ($_POST['idPaciente'] ?? 0);
        $montoTotal = (float) ($_POST['montoTotal'] ?? 0);
        $adelanto = (float) ($_POST['adelanto'] ?? 0);
        $concepto = trim($_POST['concepto'] ?? 'Adelanto de cita odontologica');

        if ($pacienteId > 0 && $montoTotal > 0 && $adelanto > 0) {
            $saldo = max(0, $montoTotal - $adelanto);
            $stmt = db()->prepare('INSERT INTO cuenta_por_cobrar (idPaciente, idCita, montoTotal, saldoPendiente, fechaRegistro, estadoDeuda, concepto) VALUES (?, ?, ?, ?, CURDATE(), ?, ?)');
            $stmt->execute([$pacienteId, $citaId, $montoTotal, $saldo, $saldo > 0 ? 'Pendiente' : 'Cancelada', $concepto]);
            db()->prepare("UPDATE cita SET estadoCita = 'Confirmada' WHERE idCita = ?")->execute([$citaId]);
        }
    }

    if ($accion === 'agendar_cita') {
        $pacienteId = (int) ($_POST['idPaciente'] ?? 0);
        $servicioId = (int) ($_POST['idServicio'] ?? 0);
        $personalId = (int) ($_POST['idPersonal'] ?? 0);
        $fechaCita = trim($_POST['fechaCita'] ?? '');
        $horaInicio = trim($_POST['horaInicio'] ?? '');
        $tipoCita = 'Regular';
        $notaCita = trim($_POST['notaCita'] ?? '');
        $horaFinPost = trim($_POST['horaFin'] ?? '');
        $montoTotal = (float) ($_POST['montoTotal'] ?? 0);
        $adelanto = max(0, (float) ($_POST['adelanto'] ?? 0));

        if ($pacienteId > 0 && $servicioId > 0 && $fechaCita !== '' && $horaInicio !== '') {
            $servicio = db()->prepare('SELECT nombre, precioBase FROM servicio_odontologico WHERE idServicio = ?');
            $servicio->execute([$servicioId]);
            $servicioRow = $servicio->fetch();
            $servicioNombre = $servicioRow ? (string) $servicioRow['nombre'] : 'Servicio odontologico';
            if ($montoTotal <= 0 && $servicioRow) {
                $montoTotal = (float) $servicioRow['precioBase'];
            }

            $horaInicio = date('H:i:s', strtotime($horaInicio));
            $horaFin = $horaFinPost !== '' ? date('H:i:s', strtotime($horaFinPost)) : date('H:i:s', strtotime($horaInicio . ' +1 hour'));
            $stmt = db()->prepare("INSERT INTO cita (idPaciente, idServicio, idPersonal, fechaCita, horaInicio, horaFin, estadoCita, tipoCita, notaCita)
                VALUES (?, ?, ?, ?, ?, ?, 'Confirmada', ?, ?)");
            $stmt->execute([$pacienteId, $servicioId, $personalId > 0 ? $personalId : null, $fechaCita, $horaInicio, $horaFin, $tipoCita, $notaCita ?: null]);
            $nuevaCitaId = (int) db()->lastInsertId();

            if ($montoTotal > 0) {
                $saldo = max(0, $montoTotal - $adelanto);
                $concepto = 'Cita - ' . $servicioNombre;
                $stmt = db()->prepare('INSERT INTO cuenta_por_cobrar (idPaciente, idCita, montoTotal, saldoPendiente, fechaRegistro, estadoDeuda, concepto) VALUES (?, ?, ?, ?, CURDATE(), ?, ?)');
                $stmt->execute([$pacienteId, $nuevaCitaId, $montoTotal, $saldo, $saldo > 0 ? 'Pendiente' : 'Cancelada', $concepto]);
            }
        }
    }

    if ($accion === 'reprogramar_cita' && $citaId > 0) {
        $servicioId = (int) ($_POST['idServicio'] ?? 0);
        $personalId = (int) ($_POST['idPersonal'] ?? 0);
        $fechaCita = trim($_POST['fechaCita'] ?? '');
        $horaInicio = trim($_POST['horaInicio'] ?? '');
        $horaFinPost = trim($_POST['horaFin'] ?? '');
        $notaCita = trim($_POST['notaCita'] ?? '');

        if ($servicioId > 0 && $fechaCita !== '' && $horaInicio !== '') {
            $horaInicio = date('H:i:s', strtotime($horaInicio));
            $horaFin = $horaFinPost !== '' ? date('H:i:s', strtotime($horaFinPost)) : date('H:i:s', strtotime($horaInicio . ' +1 hour'));
            $stmt = db()->prepare("UPDATE cita SET idServicio = ?, idPersonal = ?, fechaCita = ?, horaInicio = ?, horaFin = ?, estadoCita = 'Reprogramada', notaCita = ? WHERE idCita = ?");
            $stmt->execute([$servicioId, $personalId > 0 ? $personalId : null, $fechaCita, $horaInicio, $horaFin, $notaCita ?: null, $citaId]);
        }
    }

    if ($accion === 'programar_seguimiento' && $citaId > 0) {
        $pacienteId = (int) ($_POST['idPaciente'] ?? 0);
        $servicioId = (int) ($_POST['idServicio'] ?? 0);
        $personalId = (int) ($_POST['idPersonal'] ?? 0);
        $fechaCita = trim($_POST['fechaCita'] ?? '');
        $horaInicio = trim($_POST['horaInicio'] ?? '');
        $horaFinPost = trim($_POST['horaFin'] ?? '');
        $notaCita = trim($_POST['notaCita'] ?? 'Seguimiento de cita odontologica');

        if ($pacienteId > 0 && $servicioId > 0 && $fechaCita !== '' && $horaInicio !== '') {
            $horaInicio = date('H:i:s', strtotime($horaInicio));
            $horaFin = $horaFinPost !== '' ? date('H:i:s', strtotime($horaFinPost)) : date('H:i:s', strtotime($horaInicio . ' +30 minutes'));
            $stmt = db()->prepare("INSERT INTO cita (idPaciente, idServicio, idPersonal, fechaCita, horaInicio, horaFin, estadoCita, tipoCita, notaCita)
                VALUES (?, ?, ?, ?, ?, ?, 'Confirmada', 'Seguimiento', ?)");
            $stmt->execute([$pacienteId, $servicioId, $personalId > 0 ? $personalId : null, $fechaCita, $horaInicio, $horaFin, $notaCita ?: null]);
        }
    }

    if ($accion === 'eliminar_cita' && $citaId > 0) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $cuentasStmt = $pdo->prepare('SELECT idCuenta FROM cuenta_por_cobrar WHERE idCita = ?');
            $cuentasStmt->execute([$citaId]);
            $cuentaIds = array_map('intval', $cuentasStmt->fetchAll(PDO::FETCH_COLUMN));

            if ($cuentaIds) {
                $placeholders = implode(',', array_fill(0, count($cuentaIds), '?'));
                $pagosStmt = $pdo->prepare("SELECT idPago FROM pago WHERE idCuenta IN ($placeholders)");
                $pagosStmt->execute($cuentaIds);
                $pagoIds = array_map('intval', $pagosStmt->fetchAll(PDO::FETCH_COLUMN));

                if ($pagoIds) {
                    $pagoPlaceholders = implode(',', array_fill(0, count($pagoIds), '?'));
                    $pdo->prepare("DELETE FROM comprobante_pago WHERE idPago IN ($pagoPlaceholders)")->execute($pagoIds);
                    $pdo->prepare("DELETE FROM pago WHERE idPago IN ($pagoPlaceholders)")->execute($pagoIds);
                }

                $pdo->prepare("DELETE FROM programacion_seguimiento_pago WHERE idCuenta IN ($placeholders)")->execute($cuentaIds);
                $pdo->prepare("DELETE FROM cuenta_por_cobrar WHERE idCuenta IN ($placeholders)")->execute($cuentaIds);
            }

            $pdo->prepare('DELETE FROM programacion_seguimiento_cita WHERE idCita = ?')->execute([$citaId]);
            $pdo->prepare('DELETE FROM cita WHERE idCita = ?')->execute([$citaId]);
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
        }
    }

    if ($accion === 'crear_paciente') {
        $tipoDocumento = trim($_POST['tipoDocumento'] ?? 'DNI');
        $nroDocumento = trim($_POST['nroDocumento'] ?? '');
        $nombres = trim($_POST['nombres'] ?? '');
        $apellidos = trim($_POST['apellidos'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');

        if ($tipoDocumento !== '' && $nroDocumento !== '' && $nombres !== '' && $apellidos !== '' && $telefono !== '') {
            $exists = db()->prepare('SELECT COUNT(*) FROM paciente WHERE nroDocumento = ?');
            $exists->execute([$nroDocumento]);
            if ((int) $exists->fetchColumn() === 0) {
                $stmt = db()->prepare("INSERT INTO paciente (tipoDocumento, nroDocumento, nombres, apellidos, fechaNacimiento, sexo, telefono, direccion, estado)
                    VALUES (?, ?, ?, ?, '1900-01-01', 'No especificado', ?, 'No registrada', 1)");
                $stmt->execute([$tipoDocumento, $nroDocumento, $nombres, $apellidos, $telefono]);
            }
        }
    }

    if ($accion === 'actualizar_historia') {
        $pacienteId = (int) ($_POST['idPaciente'] ?? 0);
        if ($pacienteId > 0) {
            $stmt = db()->prepare('UPDATE paciente SET tipoDocumento = ?, nroDocumento = ?, nombres = ?, apellidos = ?, fechaNacimiento = ?, sexo = ?, telefono = ?, direccion = ? WHERE idPaciente = ?');
            $stmt->execute([
                trim($_POST['tipoDocumento'] ?? 'DNI'),
                trim($_POST['nroDocumento'] ?? ''),
                trim($_POST['nombres'] ?? ''),
                trim($_POST['apellidos'] ?? ''),
                trim($_POST['fechaNacimiento'] ?? '1900-01-01') ?: '1900-01-01',
                trim($_POST['sexo'] ?? 'No especificado'),
                trim($_POST['telefono'] ?? ''),
                trim($_POST['direccion'] ?? ''),
                $pacienteId,
            ]);

            $exists = db()->prepare('SELECT idHistoria FROM historia_clinica WHERE idPaciente = ?');
            $exists->execute([$pacienteId]);
            $historiaId = (int) ($exists->fetchColumn() ?: 0);
            if ($historiaId > 0) {
                $stmt = db()->prepare('UPDATE historia_clinica SET antecedentesMedicos = ?, antecedentesOdontologicos = ?, alergias = ?, medicacionActual = ?, motivoConsulta = ?, enfermedadActual = ?, tiempoEnfermedad = ?, signosSintomas = ?, relatoCronologico = ?, funcionesBiologicas = ?, antecedentesFamiliares = ?, antecedentesPersonales = ? WHERE idHistoria = ?');
                $stmt->execute([
                    trim($_POST['antecedentesMedicos'] ?? ''),
                    trim($_POST['antecedentesOdontologicos'] ?? ''),
                    trim($_POST['alergias'] ?? ''),
                    trim($_POST['medicacionActual'] ?? ''),
                    trim($_POST['motivoConsulta'] ?? ''),
                    trim($_POST['enfermedadActual'] ?? ''),
                    trim($_POST['tiempoEnfermedad'] ?? ''),
                    trim($_POST['signosSintomas'] ?? ''),
                    trim($_POST['relatoCronologico'] ?? ''),
                    trim($_POST['funcionesBiologicas'] ?? ''),
                    trim($_POST['antecedentesFamiliares'] ?? ''),
                    trim($_POST['antecedentesPersonales'] ?? ''),
                    $historiaId,
                ]);
            } else {
                $stmt = db()->prepare('INSERT INTO historia_clinica (idPaciente, fechaApertura, antecedentesMedicos, antecedentesOdontologicos, alergias, medicacionActual, estado, motivoConsulta, enfermedadActual, tiempoEnfermedad, signosSintomas, relatoCronologico, funcionesBiologicas, antecedentesFamiliares, antecedentesPersonales) VALUES (?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([
                    $pacienteId,
                    trim($_POST['antecedentesMedicos'] ?? ''),
                    trim($_POST['antecedentesOdontologicos'] ?? ''),
                    trim($_POST['alergias'] ?? ''),
                    trim($_POST['medicacionActual'] ?? ''),
                    'Abierta',
                    trim($_POST['motivoConsulta'] ?? ''),
                    trim($_POST['enfermedadActual'] ?? ''),
                    trim($_POST['tiempoEnfermedad'] ?? ''),
                    trim($_POST['signosSintomas'] ?? ''),
                    trim($_POST['relatoCronologico'] ?? ''),
                    trim($_POST['funcionesBiologicas'] ?? ''),
                    trim($_POST['antecedentesFamiliares'] ?? ''),
                    trim($_POST['antecedentesPersonales'] ?? ''),
                ]);
            }
        }
    }

    if (in_array($accion, ['odontologo_diagnostico', 'odontologo_tratamiento', 'odontologo_odontograma'], true) && ($_SESSION['usuario']['rol'] ?? '') === 'Odontologo') {
        $pacienteId = (int) ($_POST['idPaciente'] ?? 0);
        if ($pacienteId > 0) {
            $exists = db()->prepare('SELECT idHistoria FROM historia_clinica WHERE idPaciente = ?');
            $exists->execute([$pacienteId]);
            $historiaId = (int) ($exists->fetchColumn() ?: 0);
            if ($historiaId === 0) {
                $stmt = db()->prepare("INSERT INTO historia_clinica (idPaciente, fechaApertura, antecedentesMedicos, antecedentesOdontologicos, alergias, medicacionActual, estado) VALUES (?, CURDATE(), '', '', '', '', 'Abierta')");
                $stmt->execute([$pacienteId]);
                $historiaId = (int) db()->lastInsertId();
            }

            if ($accion === 'odontologo_diagnostico') {
                $descripcion = trim($_POST['descripcion'] ?? '');
                $observacion = trim($_POST['observacion'] ?? '');
                $estadoDiagnostico = trim($_POST['estadoDiagnostico'] ?? 'Activo');
                if ($descripcion !== '') {
                    $stmt = db()->prepare('INSERT INTO diagnostico (idHistoria, fechaDiagnostico, descripcion, observacion, estadoDiagnostico) VALUES (?, CURDATE(), ?, ?, ?)');
                    $stmt->execute([$historiaId, $descripcion, $observacion ?: null, $estadoDiagnostico]);
                }
            }

            if ($accion === 'odontologo_tratamiento') {
                $nombreTratamiento = trim($_POST['nombreTratamiento'] ?? '');
                $fechaInicio = trim($_POST['fechaInicio'] ?? date('Y-m-d')) ?: date('Y-m-d');
                $fechaFinEstimada = trim($_POST['fechaFinEstimada'] ?? '');
                $costoTotal = 0.0;
                $estadoTratamiento = trim($_POST['estadoTratamiento'] ?? 'En Proceso');
                $indicaciones = trim($_POST['indicaciones'] ?? '');

                if ($nombreTratamiento !== '') {
                    $diagnosticoId = (int) scalarQuery('SELECT idDiagnostico FROM diagnostico WHERE idHistoria = ' . $historiaId . ' ORDER BY fechaDiagnostico DESC, idDiagnostico DESC LIMIT 1', 0);
                    if ($diagnosticoId === 0) {
                        $stmt = db()->prepare("INSERT INTO diagnostico (idHistoria, fechaDiagnostico, descripcion, observacion, estadoDiagnostico) VALUES (?, CURDATE(), 'Diagnostico pendiente de detalle', NULL, 'Activo')");
                        $stmt->execute([$historiaId]);
                        $diagnosticoId = (int) db()->lastInsertId();
                    }
                    $stmt = db()->prepare('INSERT INTO tratamiento (idDiagnostico, nombreTratamiento, fechaInicio, fechaFinEstimada, costoTotal, estadoTratamiento, indicaciones) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$diagnosticoId, $nombreTratamiento, $fechaInicio, $fechaFinEstimada !== '' ? $fechaFinEstimada : null, $costoTotal, $estadoTratamiento, $indicaciones ?: null]);
                }
            }

            if ($accion === 'odontologo_odontograma') {
                $tipoDenticion = trim($_POST['tipoDenticion'] ?? 'Permanente');
                $piezas = $_POST['piezas'] ?? [];
                $piezasSeleccionadas = is_array($piezas) ? array_map('strval', $piezas) : [];
                $lesiones = [];
                foreach ($piezasSeleccionadas as $pieza) {
                    $lesion = trim($_POST['lesion_' . $pieza] ?? 'Sin lesion especificada');
                    $lesiones[] = $pieza . ': ' . $lesion;
                }
                $piezasAfectadas = implode(', ', $piezasSeleccionadas);
                $estadoPiezasDentales = implode('; ', $lesiones) ?: 'Registrado';
                $observaciones = trim($_POST['observaciones'] ?? '');

                if ($piezasAfectadas !== '') {
                    $stmt = db()->prepare('INSERT INTO odontograma (idHistoria, fechaRegistro, tipoDenticion, piezasAfectadas, estadoPiezasDentales, observaciones, estadoOdontograma) VALUES (?, CURDATE(), ?, ?, ?, ?, ?)');
                    $stmt->execute([$historiaId, $tipoDenticion, $piezasAfectadas, $estadoPiezasDentales, $observaciones ?: null, 'Registrado']);
                }
            }
        }
    }

    if ($accion === 'registrar_ingreso') {
        $pacienteId = (int) ($_POST['idPaciente'] ?? 0);
        $servicioId = (int) ($_POST['idServicio'] ?? 0);
        $cantidad = max(1, (int) ($_POST['cantidad'] ?? 1));
        $precioUnitario = (float) ($_POST['precioUnitario'] ?? 0);
        $medioPago = trim($_POST['medioPago'] ?? 'Efectivo');
        $concepto = trim($_POST['concepto'] ?? 'Ingreso por servicio odontologico');

        if ($pacienteId > 0 && ($precioUnitario > 0 || $servicioId > 0)) {
            if ($servicioId > 0) {
                $servicio = db()->prepare('SELECT nombre, precioBase FROM servicio_odontologico WHERE idServicio = ?');
                $servicio->execute([$servicioId]);
                $servicioRow = $servicio->fetch();
                if ($servicioRow) {
                    $concepto = (string) $servicioRow['nombre'];
                    if ($precioUnitario <= 0) {
                        $precioUnitario = (float) $servicioRow['precioBase'];
                    }
                }
            }

            $total = $cantidad * $precioUnitario;
            $stmt = db()->prepare("INSERT INTO cuenta_por_cobrar (idPaciente, idCita, montoTotal, saldoPendiente, fechaRegistro, estadoDeuda, concepto) VALUES (?, NULL, ?, 0, CURDATE(), 'Cancelada', ?)");
            $stmt->execute([$pacienteId, $total, $concepto]);
            $cuentaId = (int) db()->lastInsertId();

            $notaAdministrativa = trim($_POST['notaAdministrativa'] ?? '');
            $stmt = db()->prepare("INSERT INTO pago (idCuenta, fechaPago, montoPagado, medioPago, estadoPago, notaAdministrativa) VALUES (?, NOW(), ?, ?, 'Cancelada', ?)");
            $stmt->execute([$cuentaId, $total, $medioPago, $notaAdministrativa ?: null]);
            $pagoId = (int) db()->lastInsertId();

            $tipoComprobante = trim($_POST['tipoComprobante'] ?? 'Boleta');
            $stmt = db()->prepare("INSERT INTO comprobante_pago (idPago, tipoComprobante, serie, numero, fechaEmision, concepto, montoTotal, estadoComprobante) VALUES (?, ?, ?, ?, NOW(), ?, ?, 'Emitido')");
            $stmt->execute([$pagoId, $tipoComprobante, strtoupper(substr($tipoComprobante, 0, 1)) . '001', str_pad((string) $pagoId, 6, '0', STR_PAD_LEFT), $concepto, $total]);
        }
    }

    if ($accion === 'programar_seguimiento_pago') {
        $cuentaId = (int) ($_POST['idCuenta'] ?? 0);
        $fechaInicio = trim($_POST['fechaInicio'] ?? '');
        $fechaProximoPago = trim($_POST['fechaProximoPago'] ?? '');
        $montoCuota = (float) ($_POST['montoCuota'] ?? 0);
        $numeroCuotas = max(1, (int) ($_POST['numeroCuotas'] ?? 1));
        $estadoProgramacion = 'Pendiente';
        $saldoPendiente = (float) ($_POST['saldoPendiente'] ?? 0);

        if ($cuentaId > 0 && $fechaInicio !== '' && $fechaProximoPago !== '' && $montoCuota > 0 && $saldoPendiente > 0) {
            $pagadoCuenta = (float) scalarQuery('SELECT COALESCE(SUM(montoPagado), 0) FROM pago WHERE idCuenta = ' . $cuentaId, 0);
            db()->prepare("UPDATE cuenta_por_cobrar SET montoTotal = ?, saldoPendiente = ?, estadoDeuda = 'Pendiente' WHERE idCuenta = ?")->execute([$pagadoCuenta + $saldoPendiente, $saldoPendiente, $cuentaId]);
            $stmt = db()->prepare('INSERT INTO programacion_seguimiento_pago (idCuenta, fechaInicio, fechaProximoPago, montoCuota, numeroCuotas, estadoProgramacion) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$cuentaId, $fechaInicio, $fechaProximoPago, $montoCuota, $numeroCuotas, $estadoProgramacion]);
        }
    }

    if ($accion === 'registrar_pago_pendiente') {
        $cuentaId = (int) ($_POST['idCuenta'] ?? 0);
        $montoPagado = (float) ($_POST['montoPagado'] ?? 0);
        $medioPago = trim($_POST['medioPago'] ?? 'Efectivo');
        $tipoComprobante = trim($_POST['tipoComprobante'] ?? 'Boleta');
        $notaAdministrativa = trim($_POST['notaAdministrativa'] ?? '');
        $conceptoPago = trim($_POST['conceptoPago'] ?? '');

        if ($cuentaId > 0 && $montoPagado > 0) {
            $cuenta = db()->prepare('SELECT concepto, saldoPendiente FROM cuenta_por_cobrar WHERE idCuenta = ?');
            $cuenta->execute([$cuentaId]);
            $cuentaRow = $cuenta->fetch();
            if ($cuentaRow) {
                $saldoActual = (float) $cuentaRow['saldoPendiente'];
                $montoPagado = min($montoPagado, $saldoActual);
                $nuevoSaldo = max(0, $saldoActual - $montoPagado);

                $stmt = db()->prepare("INSERT INTO pago (idCuenta, fechaPago, montoPagado, medioPago, estadoPago, notaAdministrativa) VALUES (?, NOW(), ?, ?, 'Cancelada', ?)");
                $stmt->execute([$cuentaId, $montoPagado, $medioPago, $notaAdministrativa ?: null]);
                $pagoId = (int) db()->lastInsertId();

                db()->prepare('UPDATE cuenta_por_cobrar SET saldoPendiente = ?, estadoDeuda = ? WHERE idCuenta = ?')->execute([$nuevoSaldo, $nuevoSaldo > 0 ? 'Pendiente' : 'Cancelada', $cuentaId]);

                $stmt = db()->prepare("INSERT INTO comprobante_pago (idPago, tipoComprobante, serie, numero, fechaEmision, concepto, montoTotal, estadoComprobante) VALUES (?, ?, ?, ?, NOW(), ?, ?, 'Emitido')");
                $stmt->execute([$pagoId, $tipoComprobante, strtoupper(substr($tipoComprobante, 0, 1)) . '001', str_pad((string) $pagoId, 6, '0', STR_PAD_LEFT), $conceptoPago !== '' ? $conceptoPago : (string) $cuentaRow['concepto'], $montoPagado]);
            }
        }
    }

    if ($accion === 'crear_insumo') {
        $nombre = trim($_POST['nombre'] ?? '');
        $categoria = trim($_POST['categoria'] ?? '');
        $unidadMedida = trim($_POST['unidadMedida'] ?? 'Unidad');
        $stockActual = max(0, (int) ($_POST['stockActual'] ?? 0));
        $stockMinimo = max(0, (int) ($_POST['stockMinimo'] ?? 0));

        if ($nombre !== '' && $categoria !== '' && $unidadMedida !== '') {
            $stmt = db()->prepare('INSERT INTO insumo (nombre, categoria, unidadMedida, stockActual, stockMinimo, estado) VALUES (?, ?, ?, ?, ?, 1)');
            $stmt->execute([$nombre, $categoria, $unidadMedida, $stockActual, $stockMinimo]);
        }
    }

    if ($accion === 'crear_categoria_insumo') {
        $nombreCategoria = trim($_POST['nombreCategoria'] ?? '');
        if ($nombreCategoria !== '') {
            $stmt = db()->prepare('INSERT IGNORE INTO categoria_insumo (nombre, estado) VALUES (?, 1)');
            $stmt->execute([$nombreCategoria]);
        }
    }

    if ($accion === 'editar_insumo') {
        $insumoId = (int) ($_POST['idInsumo'] ?? 0);
        $nombre = trim($_POST['nombre'] ?? '');
        $categoria = trim($_POST['categoria'] ?? '');
        $unidadMedida = trim($_POST['unidadMedida'] ?? 'Unidad');
        $stockActual = max(0, (int) ($_POST['stockActual'] ?? 0));
        $stockMinimo = max(0, (int) ($_POST['stockMinimo'] ?? 0));

        if ($insumoId > 0 && $nombre !== '' && $categoria !== '' && $unidadMedida !== '') {
            $stmt = db()->prepare('UPDATE insumo SET nombre = ?, categoria = ?, unidadMedida = ?, stockActual = ?, stockMinimo = ? WHERE idInsumo = ?');
            $stmt->execute([$nombre, $categoria, $unidadMedida, $stockActual, $stockMinimo, $insumoId]);
        }
    }

    if ($accion === 'crear_requerimiento') {
        $personalId = (int) scalarQuery('SELECT idPersonal FROM personal_clinica WHERE idUsuario = ' . (int) $_SESSION['usuario']['id'] . ' LIMIT 1', 0);
        if ($personalId <= 0) {
            $personalId = (int) scalarQuery('SELECT idPersonal FROM personal_clinica ORDER BY idPersonal LIMIT 1', 0);
        }
        $fechaSolicitud = trim($_POST['fechaSolicitud'] ?? date('Y-m-d'));
        $motivo = trim($_POST['motivo'] ?? '');
        $estadoRequerimiento = 'En Evaluacion';
        $observacion = trim($_POST['observacion'] ?? '');
        $insumoId = (int) ($_POST['idInsumo'] ?? 0);
        $cantidadSolicitada = max(1, (int) ($_POST['cantidadSolicitada'] ?? 1));
        $prioridad = trim($_POST['prioridad'] ?? 'Media');
        $observacionDetalle = trim($_POST['observacionDetalle'] ?? '');

        if ($personalId > 0 && $fechaSolicitud !== '' && $motivo !== '' && $insumoId > 0) {
            $stmt = db()->prepare('INSERT INTO requerimiento_abastecimiento (idPersonal, fechaSolicitud, motivo, estadoRequerimiento, observacion) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$personalId, $fechaSolicitud, $motivo, $estadoRequerimiento, $observacion ?: null]);
            $requerimientoId = (int) db()->lastInsertId();

            $stmt = db()->prepare('INSERT INTO detalle_requerimiento (idRequerimiento, idInsumo, cantidadSolicitada, prioridad, observacion) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$requerimientoId, $insumoId, $cantidadSolicitada, $prioridad, $observacionDetalle ?: null]);
        }
    }

    if ($accion === 'editar_requerimiento') {
        $requerimientoId = (int) ($_POST['idRequerimiento'] ?? 0);
        $detalleId = (int) ($_POST['idDetalleRequerimiento'] ?? 0);
        $fechaSolicitud = trim($_POST['fechaSolicitud'] ?? date('Y-m-d'));
        $motivo = trim($_POST['motivo'] ?? '');
        $observacion = trim($_POST['observacion'] ?? '');
        $insumoId = (int) ($_POST['idInsumo'] ?? 0);
        $cantidadSolicitada = max(1, (int) ($_POST['cantidadSolicitada'] ?? 1));
        $prioridad = trim($_POST['prioridad'] ?? 'Media');
        $observacionDetalle = trim($_POST['observacionDetalle'] ?? '');

        if ($requerimientoId > 0 && $fechaSolicitud !== '' && $motivo !== '') {
            $stmt = db()->prepare('UPDATE requerimiento_abastecimiento SET fechaSolicitud = ?, motivo = ?, observacion = ? WHERE idRequerimiento = ?');
            $stmt->execute([$fechaSolicitud, $motivo, $observacion ?: null, $requerimientoId]);

            if ($detalleId > 0 && $insumoId > 0) {
                $stmt = db()->prepare('UPDATE detalle_requerimiento SET idInsumo = ?, cantidadSolicitada = ?, prioridad = ?, observacion = ? WHERE idDetalleRequerimiento = ?');
                $stmt->execute([$insumoId, $cantidadSolicitada, $prioridad, $observacionDetalle ?: null, $detalleId]);
            }
        }
    }

    if ($accion === 'desactivar_requerimiento') {
        $requerimientoId = (int) ($_POST['idRequerimiento'] ?? 0);
        if ($requerimientoId > 0) {
            db()->prepare("UPDATE requerimiento_abastecimiento SET estadoRequerimiento = 'Rechazado' WHERE idRequerimiento = ?")->execute([$requerimientoId]);
        }
    }

    if ($accion === 'eliminar_requerimiento') {
        $requerimientoId = (int) ($_POST['idRequerimiento'] ?? 0);
        if ($requerimientoId > 0) {
            db()->prepare('DELETE FROM detalle_requerimiento WHERE idRequerimiento = ?')->execute([$requerimientoId]);
            db()->prepare('DELETE FROM requerimiento_abastecimiento WHERE idRequerimiento = ?')->execute([$requerimientoId]);
        }
    }

    if ($accion === 'evaluar_requerimiento' && ($_SESSION['usuario']['rol'] ?? '') === 'Gerencia General') {
        $requerimientoId = (int) ($_POST['idRequerimiento'] ?? 0);
        $decision = trim($_POST['decision'] ?? '');
        $observacionGerencia = trim($_POST['observacionGerencia'] ?? '');
        $estadoRequerimiento = $decision === 'aprobar' ? 'Aprobado' : ($decision === 'rechazar' ? 'Rechazado' : '');

        if ($requerimientoId > 0 && $estadoRequerimiento !== '') {
            $stmt = db()->prepare('UPDATE requerimiento_abastecimiento SET estadoRequerimiento = ?, observacion = ? WHERE idRequerimiento = ?');
            $stmt->execute([$estadoRequerimiento, $observacionGerencia !== '' ? $observacionGerencia : null, $requerimientoId]);
        }
    }

    if ($accion === 'desactivar_insumo') {
        $insumoId = (int) ($_POST['idInsumo'] ?? 0);
        if ($insumoId > 0) {
            db()->prepare('UPDATE insumo SET estado = 0 WHERE idInsumo = ?')->execute([$insumoId]);
        }
    }

    if ($accion === 'activar_insumo') {
        $insumoId = (int) ($_POST['idInsumo'] ?? 0);
        if ($insumoId > 0) {
            db()->prepare('UPDATE insumo SET estado = 1 WHERE idInsumo = ?')->execute([$insumoId]);
        }
    }

    if ($accion === 'eliminar_insumo') {
        $insumoId = (int) ($_POST['idInsumo'] ?? 0);
        if ($insumoId > 0) {
            db()->prepare('DELETE FROM insumo WHERE idInsumo = ?')->execute([$insumoId]);
        }
    }

    redirect('/clinica_dental/admin/?view=' . (in_array($accion, ['crear_paciente', 'actualizar_historia'], true) ? 'historial' : ($accion === 'evaluar_requerimiento' ? 'gerencia_requerimientos' : (in_array($accion, ['registrar_ingreso', 'programar_seguimiento_pago', 'registrar_pago_pendiente'], true) ? 'finanzas' . ($accion === 'programar_seguimiento_pago' ? '&finance_tab=planes_pago' : ($accion === 'registrar_pago_pendiente' ? '&finance_tab=pagos_pendientes' : '')) : (in_array($accion, ['crear_insumo', 'crear_categoria_insumo', 'editar_insumo', 'desactivar_insumo', 'activar_insumo', 'eliminar_insumo', 'crear_requerimiento', 'editar_requerimiento', 'desactivar_requerimiento', 'eliminar_requerimiento'], true) ? 'inventario' . (in_array($accion, ['crear_requerimiento', 'editar_requerimiento', 'desactivar_requerimiento', 'eliminar_requerimiento'], true) ? '&inventory_tab=requerimientos' : '') : 'agenda')))));
}

function scalarQuery(string $sql, mixed $fallback = 0): mixed
{
    try {
        $value = db()->query($sql)->fetchColumn();
        return $value === false ? $fallback : $value;
    } catch (Throwable) {
        return $fallback;
    }
}

function rowsQuery(string $sql, array $fallback = []): array
{
    try {
        return db()->query($sql)->fetchAll();
    } catch (Throwable) {
        return $fallback;
    }
}

function appointmentParts(?string $value): ?array
{
    if (!$value) {
        return null;
    }

    $parts = explode('|', $value);
    if (count($parts) < 4) {
        return null;
    }

    return [
        'fecha' => $parts[0],
        'hora' => $parts[1],
        'servicio' => $parts[2],
        'estado' => $parts[3],
    ];
}

function shortDate(?string $date): string
{
    return $date ? date('d/m/Y', strtotime($date)) : '-';
}

function nextInstallmentDate(string $date, int $step): string
{
    return date('Y-m-d', strtotime($date . " +$step week"));
}

function planInstallments(array $plan): array
{
    $paid = (float) ($plan['montoPagado'] ?? 0);
    $amount = (float) $plan['montoCuota'];
    $installments = [];

    for ($i = 0; $i < (int) $plan['numeroCuotas']; $i++) {
        $remainingPaid = max(0, $paid - ($i * $amount));
        $paidForInstallment = min($amount, $remainingPaid);
        $pending = max(0, $amount - $paidForInstallment);
        $dueDate = nextInstallmentDate((string) $plan['fechaProximoPago'], $i);
        $installments[] = [
            'number' => $i + 1,
            'dueDate' => $dueDate,
            'amount' => $amount,
            'pending' => $pending,
            'status' => $pending <= 0 ? 'Pagada' : ($dueDate < date('Y-m-d') ? 'Vencida' : 'Pendiente'),
        ];
    }

    return $installments;
}

$view = $_GET['view'] ?? 'agenda';
$validViews = ['agenda', 'historial', 'inventario', 'finanzas', 'usuarios', 'odontologo', 'odontologo_pacientes', 'gerencia_pagos', 'gerencia_requerimientos'];
if (!in_array($view, $validViews, true)) {
    $view = 'agenda';
}
if (($_SESSION['usuario']['rol'] ?? '') === 'Odontologo' && !in_array($view, ['odontologo', 'odontologo_pacientes'], true)) {
    $view = 'odontologo';
}
if (($_SESSION['usuario']['rol'] ?? '') === 'Gerencia General' && !in_array($view, ['gerencia_pagos', 'gerencia_requerimientos'], true)) {
    $view = 'gerencia_pagos';
}
if (($_SESSION['usuario']['rol'] ?? '') === 'Asistente Dental') {
    $view = 'inventario';
}
$historialTab = $_GET['tab'] ?? 'pacientes';
if (!in_array($historialTab, ['pacientes', 'asistencias'], true)) {
    $historialTab = 'pacientes';
}
$financeTab = $_GET['finance_tab'] ?? 'ingresos';
if (!in_array($financeTab, ['ingresos', 'pagos_pendientes', 'planes_pago'], true)) {
    $financeTab = 'ingresos';
}
$inventoryTab = $_GET['inventory_tab'] ?? 'insumos';
if (!in_array($inventoryTab, ['insumos', 'requerimientos'], true)) {
    $inventoryTab = 'insumos';
}

$stats = [
    'citas' => scalarQuery('SELECT COUNT(*) FROM cita'),
    'pacientes' => scalarQuery('SELECT COUNT(*) FROM paciente'),
    'deudas' => scalarQuery("SELECT COUNT(*) FROM cuenta_por_cobrar WHERE estadoDeuda <> 'Cancelada'"),
    'stockBajo' => scalarQuery('SELECT COUNT(*) FROM insumo WHERE stockActual <= stockMinimo'),
];

$fallbackCitas = [
    ['paciente' => 'Solicitud de cita', 'servicio' => 'Limpieza dental', 'fechaCita' => date('Y-m-d'), 'horaInicio' => '09:00:00', 'horaFin' => '10:00:00', 'estadoCita' => 'Solicitada'],
    ['paciente' => 'Cuenta por cobrar', 'servicio' => 'Adelanto pendiente', 'fechaCita' => date('Y-m-d', strtotime('+1 day')), 'horaInicio' => '11:00:00', 'horaFin' => '12:00:00', 'estadoCita' => 'Pendiente'],
    ['paciente' => 'Cita confirmada', 'servicio' => 'Consulta odontologica', 'fechaCita' => date('Y-m-d', strtotime('+2 day')), 'horaInicio' => '14:00:00', 'horaFin' => '15:00:00', 'estadoCita' => 'Confirmada'],
];

$citas = rowsQuery("SELECT c.idCita, c.idPaciente, c.idServicio, c.idPersonal, c.fechaCita, c.horaInicio, c.horaFin, c.estadoCita, c.tipoCita, c.notaCita,
        CONCAT(p.nombres, ' ', p.apellidos) AS paciente,
        p.tipoDocumento, p.nroDocumento, p.telefono, p.direccion,
        s.nombre AS servicio, s.tipoServicio, s.precioBase
    FROM cita c
    INNER JOIN paciente p ON p.idPaciente = c.idPaciente
    INNER JOIN servicio_odontologico s ON s.idServicio = c.idServicio
    ORDER BY c.fechaCita ASC, c.horaInicio ASC
    LIMIT 20", $fallbackCitas);

$solicitudes = rowsQuery("SELECT c.idCita, c.idPaciente, c.idServicio, c.idPersonal, c.fechaCita, c.horaInicio, c.horaFin, c.estadoCita, c.tipoCita, c.notaCita,
        CONCAT(p.nombres, ' ', p.apellidos) AS paciente,
        p.tipoDocumento, p.nroDocumento, p.telefono, p.direccion,
        s.nombre AS servicio, s.tipoServicio, s.precioBase
    FROM cita c
    INNER JOIN paciente p ON p.idPaciente = c.idPaciente
    INNER JOIN servicio_odontologico s ON s.idServicio = c.idServicio
    WHERE c.estadoCita = 'Solicitada'
    ORDER BY c.fechaCita ASC, c.horaInicio ASC
    LIMIT 10");

$asistenciaCitas = rowsQuery("SELECT c.idCita, c.idPaciente, c.fechaCita, c.horaInicio, c.estadoCita, s.nombre AS servicio
    FROM cita c
    INNER JOIN servicio_odontologico s ON s.idServicio = c.idServicio
    ORDER BY c.fechaCita ASC, c.horaInicio ASC");

$pacientes = rowsQuery("SELECT p.idPaciente, p.tipoDocumento, p.nroDocumento, p.nombres, p.apellidos, p.fechaNacimiento, p.sexo, p.telefono, p.direccion, p.estado,
        h.idHistoria, h.fechaApertura, h.antecedentesMedicos, h.antecedentesOdontologicos, h.alergias, h.medicacionActual, h.estado AS estadoHistoria,
        h.motivoConsulta, h.enfermedadActual, h.tiempoEnfermedad, h.signosSintomas, h.relatoCronologico, h.funcionesBiologicas, h.antecedentesFamiliares, h.antecedentesPersonales,
        (SELECT CONCAT(c.fechaCita, '|', c.horaInicio, '|', s.nombre, '|', c.estadoCita)
            FROM cita c
            INNER JOIN servicio_odontologico s ON s.idServicio = c.idServicio
            WHERE c.idPaciente = p.idPaciente AND TIMESTAMP(c.fechaCita, c.horaInicio) >= NOW()
            ORDER BY c.fechaCita ASC, c.horaInicio ASC
            LIMIT 1) AS proximaCita,
        (SELECT CONCAT(c.fechaCita, '|', c.horaInicio, '|', s.nombre, '|', c.estadoCita)
            FROM cita c
            INNER JOIN servicio_odontologico s ON s.idServicio = c.idServicio
            WHERE c.idPaciente = p.idPaciente AND TIMESTAMP(c.fechaCita, c.horaInicio) < NOW()
            ORDER BY c.fechaCita DESC, c.horaInicio DESC
            LIMIT 1) AS ultimaCita,
        (SELECT t.nombreTratamiento
            FROM historia_clinica h2
            INNER JOIN diagnostico d ON d.idHistoria = h2.idHistoria
            INNER JOIN tratamiento t ON t.idDiagnostico = d.idDiagnostico
            WHERE h2.idPaciente = p.idPaciente
            ORDER BY FIELD(t.estadoTratamiento, 'En Proceso', 'Registrado', 'Finalizado', 'Cancelado'), t.fechaInicio DESC
            LIMIT 1) AS tratamientoNombre,
        (SELECT t.estadoTratamiento
            FROM historia_clinica h2
            INNER JOIN diagnostico d ON d.idHistoria = h2.idHistoria
            INNER JOIN tratamiento t ON t.idDiagnostico = d.idDiagnostico
            WHERE h2.idPaciente = p.idPaciente
            ORDER BY FIELD(t.estadoTratamiento, 'En Proceso', 'Registrado', 'Finalizado', 'Cancelado'), t.fechaInicio DESC
            LIMIT 1) AS tratamientoEstado,
        (SELECT t.fechaInicio
            FROM historia_clinica h2
            INNER JOIN diagnostico d ON d.idHistoria = h2.idHistoria
            INNER JOIN tratamiento t ON t.idDiagnostico = d.idDiagnostico
            WHERE h2.idPaciente = p.idPaciente
            ORDER BY FIELD(t.estadoTratamiento, 'En Proceso', 'Registrado', 'Finalizado', 'Cancelado'), t.fechaInicio DESC
            LIMIT 1) AS tratamientoFechaInicio,
        (SELECT d.descripcion
            FROM historia_clinica h2
            INNER JOIN diagnostico d ON d.idHistoria = h2.idHistoria
            WHERE h2.idPaciente = p.idPaciente
            ORDER BY d.fechaDiagnostico DESC
            LIMIT 1) AS diagnosticoDescripcion,
        (SELECT o.piezasAfectadas
            FROM historia_clinica h2
            INNER JOIN odontograma o ON o.idHistoria = h2.idHistoria
            WHERE h2.idPaciente = p.idPaciente
            ORDER BY o.fechaRegistro DESC
            LIMIT 1) AS piezasAfectadas
    FROM paciente p
    LEFT JOIN historia_clinica h ON h.idPaciente = p.idPaciente
    ORDER BY p.idPaciente DESC
    LIMIT 8");

$pacientesForm = rowsQuery("SELECT idPaciente, nombres, apellidos, nroDocumento FROM paciente WHERE estado = 1 ORDER BY nombres, apellidos");
$serviciosForm = rowsQuery("SELECT idServicio, nombre, tipoServicio, precioBase FROM servicio_odontologico WHERE estado = 1 ORDER BY nombre");
$personalForm = rowsQuery("SELECT idPersonal, nombres, apellidos, cargo FROM personal_clinica WHERE estado = 1 ORDER BY nombres, apellidos");

$odontologoPersonalId = 0;
$odontologoCitas = [];
$odontologoStats = ['total' => 0, 'hoy' => 0, 'proximas' => 0];
if (($_SESSION['usuario']['rol'] ?? '') === 'Odontologo') {
    $odontologoPersonalId = (int) scalarQuery('SELECT idPersonal FROM personal_clinica WHERE idUsuario = ' . (int) $_SESSION['usuario']['id'] . ' LIMIT 1', 0);
    if ($odontologoPersonalId > 0) {
        $odontologoCitas = rowsQuery("SELECT c.idCita, c.fechaCita, c.horaInicio, c.horaFin, c.estadoCita, c.tipoCita, c.notaCita,
                CONCAT(p.nombres, ' ', p.apellidos) AS paciente,
                p.tipoDocumento, p.nroDocumento, p.telefono,
                s.nombre AS servicio, s.tipoServicio
            FROM cita c
            INNER JOIN paciente p ON p.idPaciente = c.idPaciente
            INNER JOIN servicio_odontologico s ON s.idServicio = c.idServicio
            WHERE c.idPersonal = $odontologoPersonalId
                AND c.estadoCita IN ('Confirmada', 'Reprogramada', 'Asistio', 'No asistio')
            ORDER BY c.fechaCita ASC, c.horaInicio ASC");
        $odontologoStats = [
            'total' => count($odontologoCitas),
            'hoy' => (int) scalarQuery("SELECT COUNT(*) FROM cita WHERE idPersonal = $odontologoPersonalId AND fechaCita = CURDATE() AND estadoCita IN ('Confirmada', 'Reprogramada')", 0),
            'proximas' => (int) scalarQuery("SELECT COUNT(*) FROM cita WHERE idPersonal = $odontologoPersonalId AND TIMESTAMP(fechaCita, horaInicio) >= NOW() AND estadoCita IN ('Confirmada', 'Reprogramada')", 0),
        ];
    }
}

$inventario = rowsQuery('SELECT idInsumo, nombre, categoria, unidadMedida, stockActual, stockMinimo, estado FROM insumo ORDER BY nombre ASC');
$categoriasInsumo = rowsQuery('SELECT idCategoriaInsumo, nombre FROM categoria_insumo WHERE estado = 1 ORDER BY nombre');
$requerimientos = rowsQuery("SELECT r.idRequerimiento, r.fechaSolicitud, r.motivo, r.estadoRequerimiento, r.observacion,
        COALESCE(CONCAT(pc.nombres, ' ', pc.apellidos), '-') AS personal,
        COALESCE(u.tipoUsuario, '-') AS rolSolicitante,
        (SELECT d.idDetalleRequerimiento FROM detalle_requerimiento d WHERE d.idRequerimiento = r.idRequerimiento ORDER BY d.idDetalleRequerimiento LIMIT 1) AS idDetalleRequerimiento,
        (SELECT d.idInsumo FROM detalle_requerimiento d WHERE d.idRequerimiento = r.idRequerimiento ORDER BY d.idDetalleRequerimiento LIMIT 1) AS idInsumo,
        (SELECT d.cantidadSolicitada FROM detalle_requerimiento d WHERE d.idRequerimiento = r.idRequerimiento ORDER BY d.idDetalleRequerimiento LIMIT 1) AS cantidadSolicitada,
        (SELECT d.prioridad FROM detalle_requerimiento d WHERE d.idRequerimiento = r.idRequerimiento ORDER BY d.idDetalleRequerimiento LIMIT 1) AS prioridad,
        (SELECT d.observacion FROM detalle_requerimiento d WHERE d.idRequerimiento = r.idRequerimiento ORDER BY d.idDetalleRequerimiento LIMIT 1) AS observacionDetalle,
        COUNT(d.idDetalleRequerimiento) AS items,
        COALESCE(SUM(d.cantidadSolicitada), 0) AS cantidadTotal
    FROM requerimiento_abastecimiento r
    LEFT JOIN personal_clinica pc ON pc.idPersonal = r.idPersonal
    LEFT JOIN usuario u ON u.idUsuario = pc.idUsuario
    LEFT JOIN detalle_requerimiento d ON d.idRequerimiento = r.idRequerimiento
    GROUP BY r.idRequerimiento, r.fechaSolicitud, r.motivo, r.estadoRequerimiento, r.observacion, pc.nombres, pc.apellidos, u.tipoUsuario
    ORDER BY r.fechaSolicitud DESC, r.idRequerimiento DESC");
$requerimientosGerencia = array_values(array_filter($requerimientos, static fn (array $req): bool => ($req['rolSolicitante'] ?? '') === 'Asistente Dental'));

$finanzas = rowsQuery("SELECT c.idCuenta, CONCAT(p.nombres, ' ', p.apellidos) AS paciente, c.concepto, c.montoTotal, c.saldoPendiente, c.estadoDeuda
    FROM cuenta_por_cobrar c
    INNER JOIN paciente p ON p.idPaciente = c.idPaciente
    ORDER BY c.idCuenta DESC
    LIMIT 8");

$financeDate = $_GET['fecha'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $financeDate)) {
    $financeDate = date('Y-m-d');
}
$financePrevDate = date('Y-m-d', strtotime($financeDate . ' -1 day'));
$financeNextDate = date('Y-m-d', strtotime($financeDate . ' +1 day'));
$financeToday = date('Y-m-d');
$ingresos = rowsQuery("SELECT p.idPago, p.fechaPago, p.montoPagado, p.medioPago, p.estadoPago, c.concepto,
        CONCAT(pa.nombres, ' ', pa.apellidos) AS paciente,
        COALESCE(CONCAT(pc.nombres, ' ', pc.apellidos), '-') AS doctor
    FROM pago p
    INNER JOIN cuenta_por_cobrar c ON c.idCuenta = p.idCuenta
    INNER JOIN paciente pa ON pa.idPaciente = c.idPaciente
    LEFT JOIN cita ci ON ci.idCita = c.idCita
    LEFT JOIN personal_clinica pc ON pc.idPersonal = ci.idPersonal
    WHERE DATE(p.fechaPago) = '$financeDate'
    ORDER BY p.fechaPago DESC");
$ingresoTotal = array_sum(array_map(static fn (array $row): float => (float) $row['montoPagado'], $ingresos));

$pagosComprobantes = rowsQuery("SELECT p.idPago, p.fechaPago, p.montoPagado, p.medioPago, p.estadoPago, p.notaAdministrativa,
        c.concepto AS cuentaConcepto,
        CONCAT(pa.nombres, ' ', pa.apellidos) AS paciente,
        cp.tipoComprobante, cp.serie, cp.numero, cp.fechaEmision, cp.concepto AS comprobanteConcepto, cp.montoTotal, cp.estadoComprobante
    FROM pago p
    INNER JOIN cuenta_por_cobrar c ON c.idCuenta = p.idCuenta
    INNER JOIN paciente pa ON pa.idPaciente = c.idPaciente
    LEFT JOIN comprobante_pago cp ON cp.idPago = p.idPago
    ORDER BY p.fechaPago DESC, p.idPago DESC
    LIMIT 80");
$totalPagosComprobantes = array_sum(array_map(static fn (array $row): float => (float) $row['montoPagado'], $pagosComprobantes));
$comprobantesEmitidos = count(array_filter($pagosComprobantes, static fn (array $row): bool => !empty($row['numero'])));
$comprobantesPendientes = count($pagosComprobantes) - $comprobantesEmitidos;

$seguimientosPago = rowsQuery("SELECT sp.idProgramacionPago, sp.idCuenta, sp.fechaInicio, sp.fechaProximoPago, sp.montoCuota, sp.numeroCuotas, sp.estadoProgramacion,
        c.concepto, c.montoTotal, c.saldoPendiente,
        COALESCE((SELECT SUM(pg.montoPagado) FROM pago pg WHERE pg.idCuenta = c.idCuenta), 0) AS montoPagado,
        CONCAT(p.nombres, ' ', p.apellidos) AS paciente
    FROM programacion_seguimiento_pago sp
    INNER JOIN cuenta_por_cobrar c ON c.idCuenta = sp.idCuenta
    INNER JOIN paciente p ON p.idPaciente = c.idPaciente
    ORDER BY sp.fechaProximoPago ASC, sp.idProgramacionPago DESC");

$cuentasSeguimiento = rowsQuery("SELECT c.idCuenta, c.concepto, c.montoTotal, c.saldoPendiente, c.estadoDeuda,
        CONCAT(p.nombres, ' ', p.apellidos) AS paciente
    FROM cuenta_por_cobrar c
    INNER JOIN paciente p ON p.idPaciente = c.idPaciente
    WHERE c.saldoPendiente > 0 AND c.estadoDeuda <> 'Cancelada'
    ORDER BY p.nombres, p.apellidos, c.fechaRegistro DESC");

$pagosPendientes = rowsQuery("SELECT c.idCuenta, c.concepto, c.montoTotal, c.saldoPendiente, c.estadoDeuda, c.fechaRegistro,
        COALESCE(SUM(pg.montoPagado), 0) AS montoPagado,
        COUNT(DISTINCT sp.idProgramacionPago) AS planesPago,
        MAX(sp.idProgramacionPago) AS idPlanPago,
        CONCAT(p.nombres, ' ', p.apellidos) AS paciente,
        ci.fechaCita, ci.horaInicio, ci.estadoCita
    FROM cuenta_por_cobrar c
    INNER JOIN paciente p ON p.idPaciente = c.idPaciente
    LEFT JOIN cita ci ON ci.idCita = c.idCita
    LEFT JOIN pago pg ON pg.idCuenta = c.idCuenta
    LEFT JOIN programacion_seguimiento_pago sp ON sp.idCuenta = c.idCuenta AND sp.estadoProgramacion <> 'Cancelada'
    WHERE c.saldoPendiente > 0 AND c.estadoDeuda <> 'Cancelada'
    GROUP BY c.idCuenta, c.concepto, c.montoTotal, c.saldoPendiente, c.estadoDeuda, c.fechaRegistro, p.nombres, p.apellidos, ci.fechaCita, ci.horaInicio, ci.estadoCita
    ORDER BY COALESCE(ci.fechaCita, c.fechaRegistro) ASC, c.idCuenta DESC");

$cuotasPendientes = [];
foreach ($seguimientosPago as $seguimiento) {
    $saldoPendiente = (float) $seguimiento['saldoPendiente'];
    $montoCuota = (float) $seguimiento['montoCuota'];
    if ($saldoPendiente <= 0 || $montoCuota <= 0 || $seguimiento['estadoProgramacion'] === 'Cancelada') {
        continue;
    }

    $cuotasPorSaldo = (int) ceil($saldoPendiente / $montoCuota);
    $cantidadCuotas = max(1, min((int) $seguimiento['numeroCuotas'], $cuotasPorSaldo));
    for ($i = 0; $i < $cantidadCuotas; $i++) {
        $fechaVencimiento = nextInstallmentDate((string) $seguimiento['fechaProximoPago'], $i);
        $cuotasPendientes[] = [
            'paciente' => $seguimiento['paciente'],
            'concepto' => $seguimiento['concepto'],
            'numeroCuota' => $i + 1,
            'fechaVencimiento' => $fechaVencimiento,
            'monto' => min($montoCuota, $saldoPendiente - ($i * $montoCuota)),
            'estado' => $fechaVencimiento < date('Y-m-d') ? 'Vencida' : 'Pendiente',
        ];
    }
}
usort($cuotasPendientes, static fn (array $a, array $b): int => strcmp($a['fechaVencimiento'], $b['fechaVencimiento']));

$usuarios = rowsQuery('SELECT username, tipoUsuario, correo, estado, ultimoAcceso FROM usuario ORDER BY idUsuario DESC LIMIT 8');

$perfil = rowsQuery("SELECT u.username, u.tipoUsuario, u.correo, u.estado, u.fechaCreacion, u.ultimoAcceso,
        pc.nombres, pc.apellidos, pc.tipoDocumento, pc.nroDocumento, pc.cargo, pc.telefono, pc.correo AS correoPersonal
    FROM usuario u
    LEFT JOIN personal_clinica pc ON pc.idUsuario = u.idUsuario
    WHERE u.idUsuario = " . (int) $_SESSION['usuario']['id'] . "
    LIMIT 1");
$perfil = $perfil[0] ?? [
    'username' => $_SESSION['usuario']['nombre'],
    'tipoUsuario' => $_SESSION['usuario']['rol'],
    'correo' => $_SESSION['usuario']['correo'] ?? '',
    'estado' => 1,
    'fechaCreacion' => null,
    'ultimoAcceso' => null,
    'nombres' => null,
    'apellidos' => null,
    'tipoDocumento' => null,
    'nroDocumento' => null,
    'cargo' => null,
    'telefono' => null,
    'correoPersonal' => null,
];

$days = [];
$start = strtotime('today');
$dayNames = [
    1 => 'Lunes',
    2 => 'Martes',
    3 => 'Miercoles',
    4 => 'Jueves',
    5 => 'Viernes',
    6 => 'Sabado',
    7 => 'Domingo',
];
for ($i = 0; $i < 6; $i++) {
    $date = date('Y-m-d', strtotime("+$i day", $start));
    $days[$date] = $dayNames[(int) date('N', strtotime($date))];
}

$hours = range(8, 19);
$timeOptions = [];
for ($time = strtotime('08:00'); $time <= strtotime('20:00'); $time = strtotime('+30 minutes', $time)) {
    $timeOptions[] = [
        'value' => date('h:i A', $time),
        'label' => strtolower(date('g:i A', $time)),
    ];
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Panel administrativo - Milident</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body class="admin-app">
    <header class="clinic-topbar">
        <div class="top-brand-row">
            <a class="brand" href="?view=agenda">Milident</a>
            <div class="top-session">
                <details class="user-menu">
                    <summary>
                        <span class="user-avatar"><?= e(strtoupper(substr((string) $_SESSION['usuario']['nombre'], 0, 1))) ?></span>
                        <span class="user-name"><?= e($_SESSION['usuario']['nombre']) ?></span>
                    </summary>
                    <div class="user-dropdown">
                        <a href="#perfil-modal">Mi perfil</a>
                        <a class="danger" href="logout.php">Cerrar sesion</a>
                    </div>
                </details>
            </div>
        </div>
        <div class="top-menu-row">
            <nav class="main-nav">
                <?php if (($_SESSION['usuario']['rol'] ?? '') === 'Odontologo'): ?>
                    <a class="<?= $view === 'odontologo' ? 'active' : '' ?>" href="?view=odontologo">Mis citas</a>
                    <a class="<?= $view === 'odontologo_pacientes' ? 'active' : '' ?>" href="?view=odontologo_pacientes">Pacientes</a>
                <?php elseif (($_SESSION['usuario']['rol'] ?? '') === 'Gerencia General'): ?>
                    <a class="<?= $view === 'gerencia_pagos' ? 'active' : '' ?>" href="?view=gerencia_pagos">Control de pagos</a>
                    <a class="<?= $view === 'gerencia_requerimientos' ? 'active' : '' ?>" href="?view=gerencia_requerimientos">Requerimientos</a>
                <?php else: ?>
                    <a class="<?= $view === 'agenda' ? 'active' : '' ?>" href="?view=agenda">Agenda</a>
                    <a class="<?= $view === 'historial' ? 'active' : '' ?>" href="?view=historial">Pacientes</a>
                    <a class="<?= $view === 'finanzas' ? 'active' : '' ?>" href="?view=finanzas">Finanzas</a>
                    <?php if (($_SESSION['usuario']['rol'] ?? '') === 'Asistente Dental'): ?>
                        <a class="<?= $view === 'inventario' ? 'active' : '' ?>" href="?view=inventario">Inventario</a>
                    <?php endif; ?>
                <?php endif; ?>
            </nav>
            <div class="top-actions">
                <?php if (!in_array(($_SESSION['usuario']['rol'] ?? ''), ['Odontologo', 'Gerencia General'], true)): ?>
                    <button type="button" class="icon-btn">⚙</button>
                    <a class="create-btn" href="#">+ Crear</a>
                    <input class="patient-search" placeholder="Buscar paciente">
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="clinic-layout view-<?= e($view) ?>">
        <section class="workspace">
            <?php if ($view === 'odontologo'): ?>
                <span id="doctor-panel-top"></span>
                <div class="doctor-panel-head">
                    <div>
                        <span>Panel odontologico</span>
                        <h1>Mis citas programadas</h1>
                    </div>
                </div>

                <section class="data-card doctor-appointments-card patients-card">
                    <div class="patients-table-top">
                        <div>
                            <h2>Agenda del odontologo</h2>
                            <span><?= count($odontologoCitas) ?> citas registradas</span>
                        </div>
                    </div>
                    <div class="doctor-table-wrap">
                        <table class="doctor-table">
                            <thead>
                                <tr>
                                    <th>Paciente</th>
                                    <th>Servicio</th>
                                    <th>Fecha</th>
                                    <th>Horario</th>
                                    <th>Nota</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$odontologoCitas): ?>
                                    <tr><td colspan="6" class="doctor-empty-cell">No tienes citas programadas asignadas.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($odontologoCitas as $cita): ?>
                                    <tr>
                                        <td>
                                            <div class="patient-cell">
                                                <span class="patient-mini-avatar"><i class="fa-solid fa-user"></i></span>
                                                <div>
                                                    <strong><?= e($cita['paciente']) ?></strong>
                                                    <span><?= e($cita['tipoDocumento'] . ' ' . $cita['nroDocumento']) ?> · <?= e($cita['telefono']) ?></span>
                                                </div>
                                            </div>
                                        </td>
                                        <td><strong><?= e($cita['servicio']) ?></strong><span><?= e($cita['tipoServicio']) ?></span></td>
                                        <td><?= e(date('d/m/Y', strtotime((string) $cita['fechaCita']))) ?></td>
                                        <td><?= e(substr((string) $cita['horaInicio'], 0, 5)) ?> - <?= e(substr((string) $cita['horaFin'], 0, 5)) ?></td>
                                        <td><?= e($cita['notaCita'] ?: '-') ?></td>
                                        <td><a class="doctor-detail-link" href="#doctor-cita-<?= (int) $cita['idCita'] ?>"><i class="fa-regular fa-eye"></i> Ver detalle</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <?php foreach ($odontologoCitas as $cita): ?>
                    <div class="appointment-modal" id="doctor-cita-<?= (int) $cita['idCita'] ?>">
                        <a class="appointment-backdrop doctor-modal-close" href="#doctor-panel-top" aria-label="Cerrar detalle"></a>
                        <section class="appointment-detail-card doctor-detail-card" role="dialog" aria-modal="true">
                            <a class="modal-close doctor-modal-close" href="#doctor-panel-top" aria-label="Cerrar">×</a>
                            <div class="appointment-tabs">
                                <strong>Detalle de cita</strong>
                            </div>
                            <div class="appointment-detail-grid">
                                <div class="detail-column">
                                    <div class="detail-row"><span>Paciente</span><strong><?= e($cita['paciente']) ?></strong></div>
                                    <div class="detail-row"><span>Documento</span><strong><?= e($cita['tipoDocumento'] . ' ' . $cita['nroDocumento']) ?></strong></div>
                                    <div class="detail-row"><span>Telefono</span><strong><?= e($cita['telefono']) ?></strong></div>
                                    <div class="detail-row"><span>Servicio</span><strong><?= e($cita['servicio']) ?></strong></div>
                                </div>
                                <div class="detail-column">
                                    <div class="detail-row"><span>Fecha</span><strong><?= e(date('d/m/Y', strtotime((string) $cita['fechaCita']))) ?></strong></div>
                                    <div class="detail-row"><span>Horario</span><strong><?= e(substr((string) $cita['horaInicio'], 0, 5)) ?> - <?= e(substr((string) $cita['horaFin'], 0, 5)) ?></strong></div>
                                    <div class="detail-row"><span>Tipo de cita</span><strong><?= e($cita['tipoCita']) ?></strong></div>
                                </div>
                                <div class="detail-full detail-note"><span>Nota de la cita</span><p><?= e($cita['notaCita'] ?: 'Sin nota registrada') ?></p></div>
                            </div>
                        </section>
                    </div>
                <?php endforeach; ?>
            <?php elseif ($view === 'odontologo_pacientes'): ?>
                <section class="module-page doctor-patients-page">
                    <span id="doctor-patients-top"></span>
                    <div class="patients-subnav">
                        <a class="active" href="?view=odontologo_pacientes">Mis pacientes</a>
                    </div>
                    <div class="patients-head">
                        <div>
                            <h1>Todos los pacientes</h1>
                            <p><?= count($pacientes) ?> pacientes</p>
                        </div>
                        <div class="patients-tools">
                            <label><input placeholder="Nombre, apellido, doc., tlf..."><i class="fa-solid fa-magnifying-glass"></i></label>
                            <button type="button"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                        </div>
                    </div>
                    <div class="data-card patients-card">
                        <table class="patients-table"><thead><tr><th>Paciente</th><th>Proxima cita</th><th>Ultima cita</th><th>Tratamiento</th><th>Acciones</th></tr></thead><tbody>
                            <?php foreach ($pacientes as $paciente): ?>
                                <?php
                                    $proxima = appointmentParts($paciente['proximaCita'] ?? null);
                                    $ultima = appointmentParts($paciente['ultimaCita'] ?? null);
                                    $tratamientoEstado = trim((string) ($paciente['tratamientoEstado'] ?? ''));
                                    $estadoClass = strtolower(str_replace(' ', '-', $tratamientoEstado ?: 'sin-tratamiento'));
                                ?>
                                <tr>
                                    <td>
                                        <div class="patient-cell">
                                            <span class="patient-mini-avatar"><i class="fa-solid fa-user"></i></span>
                                            <div>
                                                <strong><?= e($paciente['nombres'] . ' ' . $paciente['apellidos']) ?></strong>
                                                <small><?= e($paciente['tipoDocumento'] . ' ' . $paciente['nroDocumento']) ?> · <?= e($paciente['telefono']) ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($proxima): ?>
                                            <div class="appointment-cell"><strong><?= shortDate($proxima['fecha']) ?> · <?= e(substr($proxima['hora'], 0, 5)) ?></strong><small><?= e($proxima['servicio']) ?></small><span><?= e($proxima['estado']) ?></span></div>
                                        <?php else: ?>
                                            <span class="muted-dash">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($ultima): ?>
                                            <div class="appointment-cell"><strong><?= shortDate($ultima['fecha']) ?> · <?= e(substr($ultima['hora'], 0, 5)) ?></strong><small><?= e($ultima['servicio']) ?></small><span><?= e($ultima['estado']) ?></span></div>
                                        <?php else: ?>
                                            <span class="muted-dash">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($tratamientoEstado !== ''): ?>
                                            <div class="treatment-cell"><strong><?= e($paciente['tratamientoNombre'] ?? 'Tratamiento') ?></strong><span class="treatment-pill <?= e($estadoClass) ?>"><?= e($tratamientoEstado) ?></span><small>Inicio: <?= shortDate($paciente['tratamientoFechaInicio'] ?? null) ?></small></div>
                                        <?php else: ?>
                                            <span class="muted-dash">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><a class="history-action" href="#doctor-historia-<?= (int) $paciente['idPaciente'] ?>"><i class="fa-regular fa-folder-open"></i> Actualizar historial clinico</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody></table>
                    </div>

                    <?php foreach ($pacientes as $paciente): ?>
                        <?php
                            $teeth = ['18','17','16','15','14','13','12','11','21','22','23','24','25','26','27','28','48','47','46','45','44','43','42','41','31','32','33','34','35','36','37','38'];
                            $toothPositions = [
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
                        <div class="appointment-modal doctor-history-modal" id="doctor-historia-<?= (int) $paciente['idPaciente'] ?>">
                            <a class="appointment-backdrop" href="#doctor-patients-top"></a>
                            <section class="appointment-detail-card doctor-history-card" role="dialog" aria-modal="true">
                                <a class="modal-close" href="#doctor-patients-top">×</a>
                                <input class="clinical-tab-radio" type="radio" name="clinical-tab-<?= (int) $paciente['idPaciente'] ?>" id="diag-tab-<?= (int) $paciente['idPaciente'] ?>" checked>
                                <input class="clinical-tab-radio" type="radio" name="clinical-tab-<?= (int) $paciente['idPaciente'] ?>" id="trat-tab-<?= (int) $paciente['idPaciente'] ?>">
                                <input class="clinical-tab-radio" type="radio" name="clinical-tab-<?= (int) $paciente['idPaciente'] ?>" id="odon-tab-<?= (int) $paciente['idPaciente'] ?>">
                                <div class="doctor-history-layout">
                                    <aside class="doctor-history-side">
                                        <div class="history-avatar"><i class="fa-solid fa-user"></i></div>
                                        <h2><?= e($paciente['nombres'] . ' ' . $paciente['apellidos']) ?></h2>
                                        <p><?= e($paciente['tipoDocumento'] . ' ' . $paciente['nroDocumento']) ?></p>
                                        <nav class="doctor-clinical-menu" aria-label="Opciones de historial clinico">
                                            <label class="clinical-menu-item clinical-menu-diagnostico" for="diag-tab-<?= (int) $paciente['idPaciente'] ?>"><i class="fa-solid fa-stethoscope"></i><span>Registrar diagnostico</span></label>
                                            <label class="clinical-menu-item clinical-menu-tratamiento" for="trat-tab-<?= (int) $paciente['idPaciente'] ?>"><i class="fa-solid fa-clipboard-list"></i><span>Registrar tratamiento</span></label>
                                            <label class="clinical-menu-item clinical-menu-odontograma" for="odon-tab-<?= (int) $paciente['idPaciente'] ?>"><i class="fa-solid fa-tooth"></i><span>Registrar odontograma</span></label>
                                        </nav>
                                    </aside>
                                    <div class="doctor-history-content">
                                            <form method="post" class="doctor-clinical-card clinical-panel clinical-panel-diagnostico">
                                                <input type="hidden" name="accion" value="odontologo_diagnostico">
                                                <input type="hidden" name="idPaciente" value="<?= (int) $paciente['idPaciente'] ?>">
                                                <h3>Registrar diagnostico</h3>
                                                <label class="clinical-field-card"><span>Descripcion</span><textarea name="descripcion" rows="4" required placeholder="Escribe el diagnostico clinico del paciente"></textarea></label>
                                                <label class="clinical-field-card"><span>Observacion</span><textarea name="observacion" rows="3" placeholder="Escribe observaciones adicionales"></textarea></label>
                                                <label class="clinical-field-card"><span>Estado</span><select name="estadoDiagnostico"><option>Activo</option><option>Cerrado</option></select></label>
                                                <button type="submit" class="save-action">Guardar diagnostico</button>
                                            </form>

                                            <form method="post" class="doctor-clinical-card clinical-panel clinical-panel-tratamiento treatment-form" data-patient-name="<?= e($paciente['nombres'] . ' ' . $paciente['apellidos']) ?>">
                                                <input type="hidden" name="accion" value="odontologo_tratamiento">
                                                <input type="hidden" name="idPaciente" value="<?= (int) $paciente['idPaciente'] ?>">
                                                <input type="hidden" name="estadoTratamiento" value="En Proceso">
                                                <h3>Registrar tratamiento</h3>
                                                <label class="clinical-field-card"><span>Nombre del tratamiento</span><input name="nombreTratamiento" required placeholder="Ej. Curacion dental"></label>
                                                <div class="clinical-two-cols">
                                                    <label class="clinical-field-card"><span>Fecha inicio</span><input type="date" name="fechaInicio" value="<?= date('Y-m-d') ?>" required></label>
                                                    <label class="clinical-field-card"><span>Fecha fin estimada</span><input type="date" name="fechaFinEstimada"></label>
                                                </div>
                                                <div class="clinical-field-card treatment-state-card"><span>Estado del tratamiento</span><p>Al guardar, el tratamiento queda En Proceso. Tambien puede finalizarse o cancelarse con confirmacion.</p></div>
                                                <label class="clinical-field-card"><span>Indicaciones</span><textarea name="indicaciones" rows="4" required placeholder="Escribe indicaciones, cuidados o recomendaciones para el paciente"></textarea></label>
                                                <div class="treatment-actions">
                                                    <button type="submit" class="save-action treatment-save-action" data-status="En Proceso">Guardar tratamiento</button>
                                                    <button type="button" class="save-action treatment-status-action success-save" data-status="Finalizado" data-title="Finalizar tratamiento" data-message="¿Estas seguro que deseas finalizar este tratamiento?">Finalizar tratamiento</button>
                                                    <button type="button" class="save-action treatment-status-action danger-save" data-status="Cancelado" data-title="Cancelar tratamiento" data-message="¿Estas seguro que deseas cancelar este tratamiento?">Cancelar tratamiento</button>
                                                </div>
                                            </form>

                                            <form method="post" class="doctor-clinical-card odontogram-card clinical-panel clinical-panel-odontograma">
                                                <input type="hidden" name="accion" value="odontologo_odontograma">
                                                <input type="hidden" name="idPaciente" value="<?= (int) $paciente['idPaciente'] ?>">
                                                <div class="odontogram-head">
                                                    <h3>Registrar odontograma</h3>
                                                    <label class="clinical-field-card compact"><span>Tipo denticion</span><select name="tipoDenticion"><option>Permanente</option><option>Temporal</option><option>Mixta</option></select></label>
                                                </div>
                                                <p class="odontogram-help">Selecciona una pieza y marca el tipo de lesion encontrada.</p>
                                                <div class="odontogram-board anatomical-odontogram" aria-label="Seleccionar piezas afectadas">
                                                    <img src="/clinica_dental/assets/img/odontogramanuevo.jpg" alt="Odontograma anatomico">
                                                    <?php foreach ($teeth as $tooth): ?>
                                                        <?php $position = $toothPositions[$tooth] ?? ['x' => 50, 'y' => 50]; ?>
                                                        <article class="tooth-card" style="--tooth-x: <?= (float) $position['x'] ?>%; --tooth-y: <?= (float) $position['y'] ?>%;">
                                                            <input class="tooth-active" type="radio" name="active_tooth_<?= (int) $paciente['idPaciente'] ?>" id="active-tooth-<?= (int) $paciente['idPaciente'] ?>-<?= e($tooth) ?>">
                                                            <input class="tooth-check" type="checkbox" name="piezas[]" value="<?= e($tooth) ?>" id="tooth-<?= (int) $paciente['idPaciente'] ?>-<?= e($tooth) ?>">
                                                            <label class="tooth-face" for="active-tooth-<?= (int) $paciente['idPaciente'] ?>-<?= e($tooth) ?>">
                                                                <span><?= e($tooth) ?></span>
                                                            </label>
                                                            <div class="lesion-picker">
                                                                <span>Agregar lesion</span>
                                                                <?php foreach (['Caries', 'Infeccion pulpar', 'Fractura', 'Movilidad', 'Residuo radicular', 'Erosion'] as $lesion): ?>
                                                                    <label><input type="radio" name="lesion_<?= e($tooth) ?>" value="<?= e($lesion) ?>"><span><?= e($lesion) ?></span></label>
                                                                <?php endforeach; ?>
                                                            </div>
                                                        </article>
                                                    <?php endforeach; ?>
                                                </div>
                                                <input type="hidden" name="estadoPiezasDentales" value="Lesiones registradas en odontograma">
                                                <label class="clinical-field-card"><span>Observaciones</span><textarea name="observaciones" rows="3" placeholder="Observaciones del odontograma"></textarea></label>
                                                <button type="submit" class="save-action">Guardar odontograma</button>
                                            </form>
                                    </div>
                                </div>
                            </section>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php else: ?>
                <div class="summary-row">
                    <article><span>Citas</span><strong><?= (int) $stats['citas'] ?></strong></article>
                    <article><span>Pacientes</span><strong><?= (int) $stats['pacientes'] ?></strong></article>
                    <article><span>Cuentas por cobrar</span><strong><?= (int) $stats['deudas'] ?></strong></article>
                    <article><span>Stock bajo</span><strong><?= (int) $stats['stockBajo'] ?></strong></article>
                </div>
            <?php endif; ?>

            <?php if ($view === 'agenda'): ?>
                <input class="requests-toggle" id="requests-toggle" type="checkbox">
                <div class="agenda-shell" style="--current-hour: <?= (int) date('G') ?>;">
                    <section class="agenda-main-panel">
                        <section class="agenda-toolbar">
                            <div class="date-controls">
                                <button type="button">‹</button>
                                <button type="button">Cal</button>
                                <button type="button">›</button>
                                <span class="today-pill">Hoy</span>
                                <strong><?= date('d M', $start) ?> - <?= date('d M Y', strtotime('+5 day', $start)) ?></strong>
                            </div>
                            <div class="filters">
                                <label>Estado
                                    <select><option>Todos</option><option>Solicitada</option><option>Confirmada</option><option>Cancelada</option></select>
                                </label>
                                <div class="view-switch"><button>S</button><button>D</button><button>▾</button></div>
                                <label class="requests-open" for="requests-toggle">
                                    Solicitudes de citas
                                </label>
                            </div>
                        </section>

                        <section class="calendar-board">
                            <div class="hour-head"></div>
                            <?php foreach ($days as $date => $day): ?>
                                <div class="day-head"><strong><?= e($day) ?></strong><span><?= date('d', strtotime($date)) ?></span></div>
                            <?php endforeach; ?>

                            <?php foreach ($hours as $hour): ?>
                                <div class="hour-cell"><?= $hour <= 12 ? $hour . ' a. m.' : ($hour - 12) . ' p. m.' ?></div>
                                <?php foreach ($days as $date => $_): ?>
                                    <div class="slot-cell">
                                        <?php foreach ([0, 30] as $minute): ?>
                                            <?php
                                                $slotStart = strtotime($date . ' ' . sprintf('%02d:%02d:00', $hour, $minute));
                                                $slotEnd = strtotime('+30 minutes', $slotStart);
                                                $occupied = false;
                                                foreach ($citas as $busyCita) {
                                                    if (($busyCita['fechaCita'] ?? '') !== $date) {
                                                        continue;
                                                    }
                                                    $busyStart = strtotime($date . ' ' . (string) $busyCita['horaInicio']);
                                                    $busyEnd = strtotime($date . ' ' . (string) $busyCita['horaFin']);
                                                    if ($busyStart < $slotEnd && $busyEnd > $slotStart) {
                                                        $occupied = true;
                                                        break;
                                                    }
                                                }
                                            ?>
                                            <?php if (!$occupied): ?>
                                                <a class="slot-add slot-add-<?= $minute === 0 ? 'top' : 'bottom' ?>" href="#agendar-<?= e($date) ?>-<?= sprintf('%02d%02d', $hour, $minute) ?>" aria-label="Agendar cita"></a>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                        <?php foreach ($citas as $cita): ?>
                                            <?php if (($cita['fechaCita'] ?? '') === $date && (int) substr((string) $cita['horaInicio'], 0, 2) === $hour): ?>
                                                <?php
                                                    $inicio = strtotime((string) $cita['horaInicio']);
                                                    $fin = strtotime((string) $cita['horaFin']);
                                                    $duracion = max(30, (int) (($fin - $inicio) / 60));
                                                    $slotTop = (int) date('i', $inicio) >= 30 ? 1 : 0;
                                                    $slotSpan = max(1, (int) ceil($duracion / 30));
                                                ?>
                                                <a class="appointment <?= strtolower((string) $cita['estadoCita']) ?>" href="#consulta-<?= (int) $cita['idCita'] ?>" style="--slot-top: <?= $slotTop ?>; --slot-span: <?= $slotSpan ?>;">
                                                    <strong><?= e($cita['paciente']) ?></strong>
                                                </a>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </section>

                        <?php foreach ($hours as $hour): ?>
                            <?php foreach ($days as $date => $_): ?>
                                <?php foreach ([0, 30] as $minute): ?>
                                <div class="appointment-modal" id="agendar-<?= e($date) ?>-<?= sprintf('%02d%02d', $hour, $minute) ?>">
                                    <a class="appointment-backdrop" href="#"></a>
                                    <section class="appointment-detail-card schedule-card" role="dialog" aria-modal="true">
                                        <a class="modal-close" href="#">×</a>
                                        <div class="appointment-tabs">
                                            <strong>Agendar cita</strong>
                                        </div>
                                        <form method="post" class="schedule-form">
                                            <input type="hidden" name="accion" value="agendar_cita">
                                            <label>Paciente
                                                <select name="idPaciente" required>
                                                    <option value="">Buscar</option>
                                                    <?php foreach ($pacientesForm as $pacienteForm): ?>
                                                        <option value="<?= (int) $pacienteForm['idPaciente'] ?>"><?= e($pacienteForm['nombres'] . ' ' . $pacienteForm['apellidos'] . ' - ' . $pacienteForm['nroDocumento']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label>Doctor
                                                <select name="idPersonal">
                                                    <option value="">Sin asignar</option>
                                                    <?php foreach ($personalForm as $personal): ?>
                                                        <option value="<?= (int) $personal['idPersonal'] ?>"><?= e($personal['nombres'] . ' ' . $personal['apellidos'] . ' - ' . $personal['cargo']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label>Motivo
                                                <select name="idServicio" class="motivo-select" required>
                                                    <option value="">Buscar</option>
                                                    <?php foreach ($serviciosForm as $servicioForm): ?>
                                                        <?php $duration = str_contains(strtolower((string) $servicioForm['nombre']), 'limpieza') ? 60 : 30; ?>
                                                        <option value="<?= (int) $servicioForm['idServicio'] ?>" data-duration="<?= $duration ?>" data-price="<?= e((string) $servicioForm['precioBase']) ?>"><?= e($servicioForm['nombre']) ?> · S/ <?= number_format((float) $servicioForm['precioBase'], 2) ?> · <?= $duration === 60 ? '1 h' : '30 min' ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <div class="reschedule-grid">
                                                <label>Monto total editable<input class="schedule-price" type="number" step="0.01" min="0" name="montoTotal" value="0.00" required></label>
                                                <label>Adelanto / pago inicial<input type="number" step="0.01" min="0" name="adelanto" value="0.00"></label>
                                            </div>
                                            <div class="schedule-time-editor">
                                                <span>Fecha y hora</span>
                                                <div>
                                                    <input type="date" name="fechaCita" value="<?= e($date) ?>" required>
                                                    <select name="horaInicio" class="hora-inicio" required>
                                                        <?php foreach ($timeOptions as $option): ?>
                                                            <option value="<?= e($option['value']) ?>" <?= $option['value'] === date('h:i A', strtotime(sprintf('%02d:%02d:00', $hour, $minute))) ? 'selected' : '' ?>><?= e($option['label']) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <select name="horaFin" class="hora-fin" required>
                                                        <?php foreach ($timeOptions as $option): ?>
                                                            <option value="<?= e($option['value']) ?>" <?= $option['value'] === date('h:i A', strtotime('+1 hour', strtotime(sprintf('%02d:%02d:00', $hour, $minute)))) ? 'selected' : '' ?>><?= e($option['label']) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                            </div>
                                            <label>Nota de la cita
                                                <textarea name="notaCita" rows="4" placeholder="Ej. viene por revision inicial"></textarea>
                                            </label>
                                            <div class="appointment-actions">
                                                <a class="outline-action cancel-modal" href="#">Cancelar</a>
                                                <button class="save-action" type="submit">Agendar</button>
                                            </div>
                                        </form>
                                    </section>
                                </div>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        <?php endforeach; ?>

                        <?php foreach ($citas as $cita): ?>
                            <div class="appointment-popover" id="consulta-<?= (int) $cita['idCita'] ?>">
                                <a class="popover-backdrop" href="#"></a>
                                <section class="consult-card">
                                    <a class="modal-close" href="#">×</a>
                                    <h3>Consultar cita</h3>
                                    <div class="consult-summary">
                                        <div>
                                            <strong><?= e($cita['paciente']) ?></strong>
                                            <span><?= date('h:i A', strtotime((string) $cita['horaInicio'])) ?> - <?= date('h:i A', strtotime((string) $cita['horaFin'])) ?></span>
                                            <small>Motivo: <?= e($cita['servicio']) ?></small>
                                        </div>
                                    </div>
                                    <nav class="consult-actions">
                                        <a href="#reprogramar-<?= (int) $cita['idCita'] ?>"><span><i class="fa-solid fa-calendar-days"></i></span> Reprogramar cita <b><i class="fa-solid fa-chevron-right"></i></b></a>
                                        <a href="#seguimiento-<?= (int) $cita['idCita'] ?>"><span><i class="fa-solid fa-notes-medical"></i></span> Programar seguimiento de cita <b><i class="fa-solid fa-chevron-right"></i></b></a>
                                        <a href="#asistencia-<?= (int) $cita['idCita'] ?>"><span><i class="fa-solid fa-user-check"></i></span> Registrar asistencia de cita <b><i class="fa-solid fa-chevron-right"></i></b></a>
                                        <a class="danger-option" href="#eliminar-<?= (int) $cita['idCita'] ?>"><span><i class="fa-solid fa-trash-can"></i></span> Eliminar cita <b><i class="fa-solid fa-chevron-right"></i></b></a>
                                    </nav>
                                </section>
                            </div>

                            <div class="appointment-modal" id="reprogramar-<?= (int) $cita['idCita'] ?>">
                                <a class="appointment-backdrop" href="#"></a>
                                <section class="appointment-detail-card reschedule-card" role="dialog" aria-modal="true">
                                    <a class="modal-close" href="#">×</a>
                                    <div class="appointment-tabs"><strong>Reprogramar cita</strong></div>
                                    <form method="post" class="schedule-form reschedule-form">
                                        <input type="hidden" name="accion" value="reprogramar_cita">
                                        <input type="hidden" name="idCita" value="<?= (int) $cita['idCita'] ?>">
                                        <div class="reschedule-grid">
                                            <label>Paciente<input readonly value="<?= e($cita['paciente']) ?>"></label>
                                            <label>Doctor
                                                <select name="idPersonal">
                                                    <option value="">Sin asignar</option>
                                                    <?php foreach ($personalForm as $personal): ?>
                                                        <option value="<?= (int) $personal['idPersonal'] ?>" <?= (int) ($cita['idPersonal'] ?? 0) === (int) $personal['idPersonal'] ? 'selected' : '' ?>><?= e($personal['nombres'] . ' ' . $personal['apellidos'] . ' - ' . $personal['cargo']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label>Motivo / servicio
                                                <select name="idServicio" class="motivo-select" required>
                                                    <?php foreach ($serviciosForm as $servicioForm): ?>
                                                        <?php $duration = str_contains(strtolower((string) $servicioForm['nombre']), 'limpieza') ? 60 : 30; ?>
                                                        <option value="<?= (int) $servicioForm['idServicio'] ?>" data-duration="<?= $duration ?>" data-price="<?= e((string) $servicioForm['precioBase']) ?>" <?= (int) ($cita['idServicio'] ?? 0) === (int) $servicioForm['idServicio'] ? 'selected' : '' ?>><?= e($servicioForm['nombre']) ?> · S/ <?= number_format((float) $servicioForm['precioBase'], 2) ?> · <?= $duration === 60 ? '1 h' : '30 min' ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label>Fecha<input type="date" name="fechaCita" value="<?= e($cita['fechaCita']) ?>" required></label>
                                            <label>Hora inicio
                                                <select name="horaInicio" class="hora-inicio" required>
                                                    <?php foreach ($timeOptions as $option): ?>
                                                        <option value="<?= e($option['value']) ?>" <?= $option['value'] === date('h:i A', strtotime((string) $cita['horaInicio'])) ? 'selected' : '' ?>><?= e($option['label']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label>Hora fin
                                                <select name="horaFin" class="hora-fin" required>
                                                    <?php foreach ($timeOptions as $option): ?>
                                                        <option value="<?= e($option['value']) ?>" <?= $option['value'] === date('h:i A', strtotime((string) $cita['horaFin'])) ? 'selected' : '' ?>><?= e($option['label']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label class="full-field">Nota de la cita<textarea name="notaCita" rows="4" placeholder="Motivo del cambio o indicacion para la cita"><?= e($cita['notaCita'] ?? '') ?></textarea></label>
                                        </div>
                                        <div class="appointment-actions">
                                            <a class="outline-action cancel-modal" href="#">Cancelar</a>
                                            <button class="save-action" type="submit">Reprogramar</button>
                                        </div>
                                    </form>
                                </section>
                            </div>

                            <div class="appointment-modal" id="seguimiento-<?= (int) $cita['idCita'] ?>">
                                <a class="appointment-backdrop" href="#"></a>
                                <section class="appointment-detail-card reschedule-card" role="dialog" aria-modal="true">
                                    <a class="modal-close" href="#">×</a>
                                    <div class="appointment-tabs"><strong>Programar seguimiento</strong></div>
                                    <form method="post" class="schedule-form reschedule-form">
                                        <input type="hidden" name="accion" value="programar_seguimiento">
                                        <input type="hidden" name="idCita" value="<?= (int) $cita['idCita'] ?>">
                                        <input type="hidden" name="idPaciente" value="<?= (int) $cita['idPaciente'] ?>">
                                        <div class="reschedule-grid">
                                            <label>Paciente<input readonly value="<?= e($cita['paciente']) ?>"></label>
                                            <label>Doctor
                                                <select name="idPersonal">
                                                    <option value="">Sin asignar</option>
                                                    <?php foreach ($personalForm as $personal): ?>
                                                        <option value="<?= (int) $personal['idPersonal'] ?>" <?= (int) ($cita['idPersonal'] ?? 0) === (int) $personal['idPersonal'] ? 'selected' : '' ?>><?= e($personal['nombres'] . ' ' . $personal['apellidos'] . ' - ' . $personal['cargo']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label>Motivo del seguimiento
                                                <select name="idServicio" class="motivo-select" required>
                                                    <?php foreach ($serviciosForm as $servicioForm): ?>
                                                        <?php $duration = str_contains(strtolower((string) $servicioForm['nombre']), 'limpieza') ? 60 : 30; ?>
                                                        <option value="<?= (int) $servicioForm['idServicio'] ?>" data-duration="<?= $duration ?>" data-price="<?= e((string) $servicioForm['precioBase']) ?>" <?= (int) ($cita['idServicio'] ?? 0) === (int) $servicioForm['idServicio'] ? 'selected' : '' ?>><?= e($servicioForm['nombre']) ?> · S/ <?= number_format((float) $servicioForm['precioBase'], 2) ?> · <?= $duration === 60 ? '1 h' : '30 min' ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label>Fecha<input type="date" name="fechaCita" value="<?= e(date('Y-m-d', strtotime((string) $cita['fechaCita'] . ' +7 days'))) ?>" required></label>
                                            <label>Hora inicio
                                                <select name="horaInicio" class="hora-inicio" required>
                                                    <?php foreach ($timeOptions as $option): ?>
                                                        <option value="<?= e($option['value']) ?>" <?= $option['value'] === date('h:i A', strtotime((string) $cita['horaInicio'])) ? 'selected' : '' ?>><?= e($option['label']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label>Hora fin
                                                <select name="horaFin" class="hora-fin" required>
                                                    <?php foreach ($timeOptions as $option): ?>
                                                        <option value="<?= e($option['value']) ?>" <?= $option['value'] === date('h:i A', strtotime((string) $cita['horaFin'])) ? 'selected' : '' ?>><?= e($option['label']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label class="full-field">Indicaciones de seguimiento<textarea name="notaCita" rows="4" placeholder="Ej. control de evolucion, revision de tratamiento o nueva indicacion">Seguimiento de <?= e($cita['servicio']) ?></textarea></label>
                                        </div>
                                        <div class="appointment-actions">
                                            <a class="outline-action cancel-modal" href="#">Cancelar</a>
                                            <button class="save-action" type="submit">Programar seguimiento</button>
                                        </div>
                                    </form>
                                </section>
                            </div>

                            <div class="appointment-modal" id="asistencia-<?= (int) $cita['idCita'] ?>">
                                <a class="appointment-backdrop" href="#"></a>
                                <section class="appointment-detail-card confirm-card" role="dialog" aria-modal="true">
                                    <a class="modal-close" href="#">×</a>
                                    <i class="fa-solid fa-user-check confirm-icon success"></i>
                                    <h3>Registrar asistencia</h3>
                                    <p>¿Estas seguro que deseas marcar la asistencia de <?= e($cita['paciente']) ?>?</p>
                                    <form method="post" class="appointment-actions">
                                        <input type="hidden" name="accion" value="cambiar_estado">
                                        <input type="hidden" name="idCita" value="<?= (int) $cita['idCita'] ?>">
                                        <input type="hidden" name="estadoCita" value="Asistio">
                                        <a class="outline-action cancel-modal" href="#">Cancelar</a>
                                        <button class="save-action" type="submit">Marcar asistencia</button>
                                    </form>
                                </section>
                            </div>

                            <div class="appointment-modal" id="eliminar-<?= (int) $cita['idCita'] ?>">
                                <a class="appointment-backdrop" href="#"></a>
                                <section class="appointment-detail-card confirm-card" role="dialog" aria-modal="true">
                                    <a class="modal-close" href="#">×</a>
                                    <i class="fa-solid fa-triangle-exclamation confirm-icon danger"></i>
                                    <h3>Eliminar cita</h3>
                                    <p>¿Estas seguro que deseas eliminar la cita de <?= e($cita['paciente']) ?>? Esta accion la borrara de la base de datos y de la agenda.</p>
                                    <form method="post" class="appointment-actions">
                                        <input type="hidden" name="accion" value="eliminar_cita">
                                        <input type="hidden" name="idCita" value="<?= (int) $cita['idCita'] ?>">
                                        <a class="outline-action cancel-modal" href="#">Cancelar</a>
                                        <button class="save-action danger-save" type="submit">Eliminar cita</button>
                                    </form>
                                </section>
                            </div>
                        <?php endforeach; ?>
                    </section>

                    <aside class="request-panel">
                        <div class="request-panel-head">
                            <div>
                                <span>Notificaciones</span>
                                <strong>Solicitudes de cita</strong>
                            </div>
                            <label class="request-close" for="requests-toggle" title="Ocultar solicitudes">→</label>
                        </div>

                        <?php if (!$solicitudes): ?>
                            <div class="empty-requests">No hay solicitudes pendientes.</div>
                        <?php endif; ?>

                        <?php foreach ($solicitudes as $solicitud): ?>
                            <article class="request-card">
                                <div class="patient-avatar"><span></span></div>
                                <div class="request-info">
                                    <strong><?= e($solicitud['paciente']) ?></strong>
                                    <span><?= e($solicitud['servicio']) ?></span>
                                    <small><?= e($solicitud['fechaCita']) ?> · <?= substr((string) $solicitud['horaInicio'], 0, 5) ?></small>
                                </div>
                                <details class="request-menu">
                                    <summary>⋮</summary>
                                    <div>
                                        <a href="#cita-<?= (int) $solicitud['idCita'] ?>">Ver detalle</a>
                                        <a href="#confirmar-solicitud-<?= (int) $solicitud['idCita'] ?>">Confirmar</a>
                                        <a class="danger" href="#rechazar-solicitud-<?= (int) $solicitud['idCita'] ?>">Rechazar</a>
                                    </div>
                                </details>
                            </article>
                        <?php endforeach; ?>
                    </aside>

                </div>

                <?php foreach ($solicitudes as $solicitud): ?>
                    <div class="appointment-modal" id="cita-<?= (int) $solicitud['idCita'] ?>">
                        <a class="appointment-backdrop" href="#"></a>
                        <section class="appointment-detail-card" role="dialog" aria-modal="true">
                            <a class="modal-close" href="#">×</a>
                            <div class="appointment-tabs">
                                <strong>Datos de la cita</strong>
                                <a href="#cuenta-<?= (int) $solicitud['idCita'] ?>">Cuenta por cobrar</a>
                            </div>
                            <div class="appointment-detail-grid">
                                <div class="detail-column">
                                    <div class="detail-row"><span>Paciente</span><strong><?= e($solicitud['paciente']) ?></strong></div>
                                    <div class="detail-row"><span>Documento</span><strong><?= e($solicitud['tipoDocumento'] . ' ' . $solicitud['nroDocumento']) ?></strong></div>
                                    <div class="detail-row"><span>Telefono</span><strong><?= e($solicitud['telefono']) ?></strong></div>
                                    <div class="detail-row"><span>Servicio</span><strong><?= e($solicitud['servicio']) ?></strong></div>
                                    <div class="detail-row"><span>Tipo de cita</span><strong><?= e($solicitud['tipoCita']) ?></strong></div>
                                </div>
                                <div class="detail-column">
                                    <div class="detail-row"><span>Fecha</span><strong><?= e($solicitud['fechaCita']) ?></strong></div>
                                    <div class="detail-row"><span>Hora inicio</span><strong><?= substr((string) $solicitud['horaInicio'], 0, 5) ?></strong></div>
                                    <div class="detail-row"><span>Estado</span><strong class="state-pill"><?= e($solicitud['estadoCita']) ?></strong></div>
                                    <div class="detail-row"><span>Precio base</span><strong>S/ <?= number_format((float) $solicitud['precioBase'], 2) ?></strong></div>
                                </div>
                                <div class="detail-full detail-note"><span>Nota de la cita</span><p><?= e($solicitud['notaCita'] ?? 'Sin nota registrada') ?></p></div>
                            </div>
                            <div class="appointment-actions">
                                <a class="outline-danger" href="#rechazar-solicitud-<?= (int) $solicitud['idCita'] ?>">Rechazar</a>
                                <a class="save-action next-action" href="#cuenta-<?= (int) $solicitud['idCita'] ?>">Siguiente</a>
                            </div>
                        </section>
                    </div>

                    <div class="appointment-modal" id="cuenta-<?= (int) $solicitud['idCita'] ?>">
                        <a class="appointment-backdrop" href="#"></a>
                        <section class="appointment-detail-card account-card" role="dialog" aria-modal="true">
                            <a class="modal-close" href="#">×</a>
                            <div class="appointment-tabs">
                                <a href="#cita-<?= (int) $solicitud['idCita'] ?>">Datos de la cita</a>
                                <strong>Cuenta por cobrar</strong>
                            </div>
                            <form method="post" class="account-form" data-paciente="<?= e($solicitud['paciente']) ?>" data-telefono="<?= e($solicitud['telefono']) ?>" data-servicio="<?= e($solicitud['servicio']) ?>" data-fecha="<?= e($solicitud['fechaCita']) ?>" data-hora="<?= e(substr((string) $solicitud['horaInicio'], 0, 5)) ?>">
                                <input type="hidden" name="accion" value="registrar_cuenta">
                                <input type="hidden" name="idCita" value="<?= (int) $solicitud['idCita'] ?>">
                                <input type="hidden" name="idPaciente" value="<?= (int) $solicitud['idPaciente'] ?>">
                                <div class="appointment-detail-grid">
                                    <div class="detail-column">
                                        <div class="detail-row"><span>Paciente</span><strong><?= e($solicitud['paciente']) ?></strong></div>
                                        <div class="detail-row"><span>Cita</span><strong><?= e($solicitud['fechaCita']) ?> · <?= substr((string) $solicitud['horaInicio'], 0, 5) ?></strong></div>
                                        <div class="detail-row"><span>Servicio</span><strong><?= e($solicitud['servicio']) ?></strong></div>
                                    </div>
                                    <div class="detail-column editable-account">
                                        <label>Concepto<input name="concepto" required value="Adelanto de cita - <?= e($solicitud['servicio']) ?>"></label>
                                        <label>Monto total<input type="number" step="0.01" min="0" name="montoTotal" required value="<?= number_format((float) $solicitud['precioBase'], 2, '.', '') ?>"></label>
                                        <label>Adelanto de cita<input type="number" step="0.01" min="0.01" name="adelanto" required placeholder="Ingrese adelanto"></label>
                                        <p class="account-whatsapp-note">Al registrar se abrira WhatsApp con el detalle del adelanto y los metodos de pago.</p>
                                    </div>
                                </div>
                                <div class="appointment-actions">
                                    <a class="outline-action" href="#cita-<?= (int) $solicitud['idCita'] ?>">Volver</a>
                                    <button type="submit" class="save-action">Enviar WhatsApp y registrar cuenta</button>
                                </div>
                            </form>
                        </section>
                    </div>

                    <div class="appointment-modal" id="confirmar-solicitud-<?= (int) $solicitud['idCita'] ?>">
                        <a class="appointment-backdrop" href="#"></a>
                        <section class="appointment-detail-card confirm-card" role="dialog" aria-modal="true">
                            <a class="modal-close" href="#">×</a>
                            <i class="fa-solid fa-circle-check confirm-icon success"></i>
                            <h3>Confirmar solicitud</h3>
                            <p>¿Estas seguro que deseas confirmar la cita de <?= e($solicitud['paciente']) ?>?</p>
                            <form method="post" class="appointment-actions">
                                <input type="hidden" name="accion" value="cambiar_estado">
                                <input type="hidden" name="idCita" value="<?= (int) $solicitud['idCita'] ?>">
                                <input type="hidden" name="estadoCita" value="Confirmada">
                                <a class="outline-action cancel-modal" href="#">Cancelar</a>
                                <button class="save-action" type="submit">Confirmar</button>
                            </form>
                        </section>
                    </div>

                    <div class="appointment-modal" id="rechazar-solicitud-<?= (int) $solicitud['idCita'] ?>">
                        <a class="appointment-backdrop" href="#"></a>
                        <section class="appointment-detail-card confirm-card" role="dialog" aria-modal="true">
                            <a class="modal-close" href="#">×</a>
                            <i class="fa-solid fa-triangle-exclamation confirm-icon danger"></i>
                            <h3>Rechazar solicitud</h3>
                            <p>¿Estas seguro que deseas rechazar la cita de <?= e($solicitud['paciente']) ?>?</p>
                            <form method="post" class="appointment-actions">
                                <input type="hidden" name="accion" value="cambiar_estado">
                                <input type="hidden" name="idCita" value="<?= (int) $solicitud['idCita'] ?>">
                                <input type="hidden" name="estadoCita" value="Rechazada">
                                <a class="outline-action cancel-modal" href="#">Cancelar</a>
                                <button class="save-action danger-save" type="submit">Rechazar</button>
                            </form>
                        </section>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($view === 'historial'): ?>
                <section class="module-page">
                    <div class="patients-subnav">
                        <a class="<?= $historialTab === 'pacientes' ? 'active' : '' ?>" href="?view=historial&tab=pacientes">Mis pacientes</a>
                        <a class="<?= $historialTab === 'asistencias' ? 'active' : '' ?>" href="?view=historial&tab=asistencias">Asistencias</a>
                    </div>
                    <?php if ($historialTab === 'pacientes'): ?>
                    <div class="patients-head">
                        <div>
                            <h1>Todos los pacientes</h1>
                            <p><?= count($pacientes) ?> pacientes</p>
                        </div>
                        <div class="patients-tools">
                            <a class="create-btn" href="#nuevo-paciente">Nuevo Paciente</a>
                            <label><input placeholder="Nombre, apellido, doc., tlf..."><i class="fa-solid fa-magnifying-glass"></i></label>
                            <button type="button"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                        </div>
                    </div>
                    <div class="data-card patients-card">
                        <table class="patients-table"><thead><tr><th>Paciente</th><th>Proxima cita</th><th>Ultima cita</th><th>Tratamiento</th><th>Acciones</th></tr></thead><tbody>
                            <?php foreach ($pacientes as $paciente): ?>
                                <?php
                                    $proxima = appointmentParts($paciente['proximaCita'] ?? null);
                                    $ultima = appointmentParts($paciente['ultimaCita'] ?? null);
                                    $tratamientoEstado = trim((string) ($paciente['tratamientoEstado'] ?? ''));
                                    $estadoClass = strtolower(str_replace(' ', '-', $tratamientoEstado ?: 'sin-tratamiento'));
                                ?>
                                <tr>
                                    <td>
                                        <div class="patient-cell">
                                            <span class="patient-mini-avatar"><i class="fa-solid fa-user"></i></span>
                                            <div>
                                                <strong><?= e($paciente['nombres'] . ' ' . $paciente['apellidos']) ?></strong>
                                                <small><?= e($paciente['tipoDocumento'] . ' ' . $paciente['nroDocumento']) ?> · <?= e($paciente['telefono']) ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($proxima): ?>
                                            <div class="appointment-cell"><strong><?= shortDate($proxima['fecha']) ?> · <?= e(substr($proxima['hora'], 0, 5)) ?></strong><small><?= e($proxima['servicio']) ?></small><span><?= e($proxima['estado']) ?></span></div>
                                        <?php else: ?>
                                            <span class="muted-dash">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($ultima): ?>
                                            <div class="appointment-cell"><strong><?= shortDate($ultima['fecha']) ?> · <?= e(substr($ultima['hora'], 0, 5)) ?></strong><small><?= e($ultima['servicio']) ?></small><span><?= e($ultima['estado']) ?></span></div>
                                        <?php else: ?>
                                            <span class="muted-dash">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($tratamientoEstado !== ''): ?>
                                            <div class="treatment-cell"><strong><?= e($paciente['tratamientoNombre'] ?? 'Tratamiento') ?></strong><span class="treatment-pill <?= e($estadoClass) ?>"><?= e($tratamientoEstado) ?></span><small>Inicio: <?= shortDate($paciente['tratamientoFechaInicio'] ?? null) ?></small></div>
                                        <?php else: ?>
                                            <span class="muted-dash">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><a class="history-action" href="#historia-<?= (int) $paciente['idPaciente'] ?>"><i class="fa-regular fa-folder-open"></i> Abrir historia</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody></table>
                    </div>

                    <div class="appointment-modal" id="nuevo-paciente">
                        <a class="appointment-backdrop" href="#"></a>
                        <section class="appointment-detail-card patient-create-card" role="dialog" aria-modal="true">
                            <a class="modal-close" href="#">×</a>
                            <h2>Crear nuevo paciente</h2>
                            <form method="post" class="patient-create-form">
                                <input type="hidden" name="accion" value="crear_paciente">
                                <label><span class="field-title">Documento <em>*</em></span>
                                    <div class="document-field">
                                        <select name="tipoDocumento" required>
                                            <option value="DNI">DNI</option>
                                            <option value="Pasaporte">Pasaporte</option>
                                            <option value="C.E.">C.E.</option>
                                            <option value="RUC">RUC</option>
                                            <option value="Otros">Otros</option>
                                        </select>
                                        <input name="nroDocumento" placeholder="98765431" required>
                                    </div>
                                </label>
                                <label><span class="field-title">Nombres <em>*</em></span><input name="nombres" placeholder="Maria Clara" required></label>
                                <label><span class="field-title">Apellidos <em>*</em></span><input name="apellidos" placeholder="Paterno Materno" required></label>
                                <label><span class="field-title">Telefono <em>*</em></span>
                                    <div class="phone-field">
                                        <span><b>🇵🇪</b> +51</span>
                                        <input name="telefono" placeholder="Ejemplo: 999 123 456" required>
                                    </div>
                                </label>
                                <div class="patient-create-actions">
                                    <a class="outline-action cancel-modal" href="#">Cancelar</a>
                                    <button class="save-action" type="submit">Crear</button>
                                </div>
                            </form>
                        </section>
                    </div>

                    <?php foreach ($pacientes as $paciente): ?>
                        <div class="appointment-modal history-modal" id="historia-<?= (int) $paciente['idPaciente'] ?>">
                            <a class="appointment-backdrop" href="#"></a>
                            <section class="appointment-detail-card history-card" role="dialog" aria-modal="true">
                                <a class="modal-close" href="#">×</a>
                                <aside class="history-sidebar">
                                    <div class="history-cover"></div>
                                    <span class="history-photo"><i class="fa-solid fa-user"></i></span>
                                    <h2><?= e($paciente['nombres'] . ' ' . $paciente['apellidos']) ?></h2>
                                    <p>Creado el <?= shortDate($paciente['fechaApertura'] ?? null) ?></p>
                                    <nav>
                                        <a class="active" href="#" data-history-tab="datos"><i class="fa-regular fa-id-card"></i> Datos personales</a>
                                        <a href="#" data-history-tab="clinica"><i class="fa-regular fa-clipboard"></i> Historia clinica</a>
                                    </nav>
                                </aside>
                                <form method="post" class="history-main">
                                    <input type="hidden" name="accion" value="actualizar_historia">
                                    <input type="hidden" name="idPaciente" value="<?= (int) $paciente['idPaciente'] ?>">
                                    <div class="history-top-tabs">
                                        <button class="active" type="button" data-history-tab="datos">Datos personales</button>
                                        <button type="button" data-history-tab="clinica">Historia clinica</button>
                                    </div>
                                    <section class="history-panel history-screen active" data-history-screen="datos">
                                        <div class="history-form-grid">
                                            <label>Nombres<input name="nombres" value="<?= e($paciente['nombres']) ?>" required></label>
                                            <label>Apellidos<input name="apellidos" value="<?= e($paciente['apellidos']) ?>" required></label>
                                            <label>Documento<div class="readonly-combo"><select name="tipoDocumento"><option value="DNI" <?= $paciente['tipoDocumento'] === 'DNI' ? 'selected' : '' ?>>DNI</option><option value="Pasaporte" <?= $paciente['tipoDocumento'] === 'Pasaporte' ? 'selected' : '' ?>>Pasaporte</option><option value="C.E." <?= $paciente['tipoDocumento'] === 'C.E.' ? 'selected' : '' ?>>C.E.</option><option value="RUC" <?= $paciente['tipoDocumento'] === 'RUC' ? 'selected' : '' ?>>RUC</option><option value="Otros" <?= $paciente['tipoDocumento'] === 'Otros' ? 'selected' : '' ?>>Otros</option></select><input name="nroDocumento" value="<?= e($paciente['nroDocumento']) ?>" required></div></label>
                                            <label>Telefono<div class="readonly-combo"><span>🇵🇪 +51</span><input name="telefono" value="<?= e($paciente['telefono']) ?>" required></div></label>
                                            <label>F. nacimiento<input type="date" name="fechaNacimiento" value="<?= e($paciente['fechaNacimiento'] ?? '') ?>"></label>
                                            <label>Sexo<select name="sexo"><option value="No especificado" <?= ($paciente['sexo'] ?? '') === 'No especificado' ? 'selected' : '' ?>>No especificado</option><option value="Femenino" <?= ($paciente['sexo'] ?? '') === 'Femenino' ? 'selected' : '' ?>>Femenino</option><option value="Masculino" <?= ($paciente['sexo'] ?? '') === 'Masculino' ? 'selected' : '' ?>>Masculino</option></select></label>
                                            <label class="wide-field">Direccion<input name="direccion" value="<?= e($paciente['direccion'] ?: '-') ?>"></label>
                                        </div>
                                    </section>
                                    <section class="history-panel history-screen" data-history-screen="clinica">
                                        <div class="clinical-grid">
                                            <article><h3>Historia</h3><label>Fecha apertura<input readonly value="<?= shortDate($paciente['fechaApertura'] ?? null) ?>"></label><label>Motivo de consulta<textarea name="motivoConsulta" rows="3"><?= e($paciente['motivoConsulta'] ?: '') ?></textarea></label></article>
                                            <article><h3>Enfermedad actual</h3><label>Tiempo de enfermedad<input name="tiempoEnfermedad" value="<?= e($paciente['tiempoEnfermedad'] ?: '') ?>"></label><label>Descripcion<textarea name="enfermedadActual" rows="3"><?= e($paciente['enfermedadActual'] ?: '') ?></textarea></label></article>
                                            <article><h3>Signos y sintomas</h3><textarea name="signosSintomas" rows="5"><?= e($paciente['signosSintomas'] ?: '') ?></textarea></article>
                                            <article><h3>Relato cronologico</h3><textarea name="relatoCronologico" rows="5"><?= e($paciente['relatoCronologico'] ?: '') ?></textarea></article>
                                            <article><h3>Funciones biologicas</h3><textarea name="funcionesBiologicas" rows="5"><?= e($paciente['funcionesBiologicas'] ?: '') ?></textarea></article>
                                            <article><h3>Antecedentes medicos</h3><textarea name="antecedentesMedicos" rows="4"><?= e($paciente['antecedentesMedicos'] ?: '') ?></textarea></article>
                                            <article><h3>Antecedentes odontologicos</h3><textarea name="antecedentesOdontologicos" rows="4"><?= e($paciente['antecedentesOdontologicos'] ?: '') ?></textarea></article>
                                            <article><h3>Antecedentes familiares</h3><textarea name="antecedentesFamiliares" rows="4"><?= e($paciente['antecedentesFamiliares'] ?: '') ?></textarea></article>
                                            <article><h3>Antecedentes personales</h3><textarea name="antecedentesPersonales" rows="4"><?= e($paciente['antecedentesPersonales'] ?: '') ?></textarea></article>
                                            <article><h3>Alergias</h3><textarea name="alergias" rows="4"><?= e($paciente['alergias'] ?: '') ?></textarea></article>
                                            <article><h3>Medicacion actual</h3><textarea name="medicacionActual" rows="4"><?= e($paciente['medicacionActual'] ?: '') ?></textarea></article>
                                            <article><h3>Diagnostico reciente</h3><p><?= e($paciente['diagnosticoDescripcion'] ?: '-') ?></p></article>
                                            <article class="wide-field"><h3>Tratamiento</h3>
                                                <?php if (trim((string) ($paciente['tratamientoEstado'] ?? '')) !== ''): ?>
                                                    <p><b><?= e($paciente['tratamientoNombre'] ?? 'Tratamiento') ?></b></p>
                                                    <span class="treatment-pill <?= e(strtolower(str_replace(' ', '-', (string) $paciente['tratamientoEstado']))) ?>"><?= e($paciente['tratamientoEstado']) ?></span>
                                                    <p>Inicio: <?= shortDate($paciente['tratamientoFechaInicio'] ?? null) ?></p>
                                                <?php else: ?>
                                                    <p>-</p>
                                                <?php endif; ?>
                                            </article>
                                        </div>
                                    </section>
                                    <div class="history-form-actions">
                                        <a class="outline-action cancel-modal" href="#">Cancelar</a>
                                        <button class="save-action" type="submit">Guardar</button>
                                    </div>
                                </form>
                            </section>
                        </div>
                    <?php endforeach; ?>
                    <?php else: ?>
                        <div class="attendance-view">
                        <?php
                            $attendanceMonths = [3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto'];
                            $attendanceByPatient = [];
                            foreach ($asistenciaCitas as $citaAsistencia) {
                                $attendanceByPatient[(int) $citaAsistencia['idPaciente']][(int) date('n', strtotime((string) $citaAsistencia['fechaCita']))][] = $citaAsistencia;
                            }
                            $attendanceClass = static function (string $estado): string {
                                $estado = strtolower($estado);
                                if (in_array($estado, ['cancelada', 'rechazada'], true)) {
                                    return 'cancelled';
                                }
                                if (in_array($estado, ['asistio', 'atendida', 'atendido'], true)) {
                                    return 'attended';
                                }
                                return 'pending';
                            };
                        ?>
                        <div class="attendance-toolbar">
                            <div class="attendance-headline">
                                <h1>Mis asistencias</h1>
                                <p><?= count($pacientes) ?> pacientes</p>
                            </div>
                            <div class="attendance-controls">
                                <div class="attendance-legend" title="Ver leyenda">
                                    <span class="legend-dot pending"></span>
                                    <span class="legend-dot cancelled"></span>
                                    <span class="legend-dot attended"></span>
                                    <div class="legend-popover">
                                        <p>El numero dentro de cada circulo indica el dia en la que se agendo la cita</p>
                                        <div><span class="day-dot pending">10</span> El dia 10 hubo/hay una cita pendiente</div>
                                        <div><span class="day-dot cancelled">15</span> El dia 15 hubo una cita y fue cancelada</div>
                                        <div><span class="day-dot attended">20</span> El dia 20 hubo una cita y fue atendido</div>
                                    </div>
                                </div>
                                <label class="attendance-search"><input placeholder="Buscar a un paciente"><i class="fa-solid fa-magnifying-glass"></i></label>
                                <button type="button" class="attendance-more"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                            </div>
                        </div>
                        <div class="attendance-card">
                            <table class="attendance-table">
                                <thead><tr><th>Paciente</th><?php foreach ($attendanceMonths as $monthName): ?><th class="<?= $monthName === 'julio' ? 'current-month' : '' ?>"><?= e($monthName) ?></th><?php endforeach; ?></tr></thead>
                                <tbody>
                                <?php foreach ($pacientes as $paciente): ?>
                                    <tr>
                                        <td>
                                            <div class="patient-cell">
                                                <span class="patient-mini-avatar"><i class="fa-solid fa-user"></i></span>
                                                <div><strong><?= e($paciente['nombres'] . ' ' . $paciente['apellidos']) ?></strong><small><?= e($paciente['tipoDocumento'] . ' ' . $paciente['nroDocumento']) ?> · <?= e($paciente['telefono']) ?></small></div>
                                            </div>
                                        </td>
                                        <?php foreach ($attendanceMonths as $month => $monthName): ?>
                                            <?php $monthCitas = $attendanceByPatient[(int) $paciente['idPaciente']][$month] ?? []; ?>
                                            <td>
                                                <?php if (count($monthCitas) > 3): ?>
                                                    <a class="many-appointments" href="#citas-mes-<?= (int) $paciente['idPaciente'] ?>-<?= (int) $month ?>">varias citas</a>
                                                <?php elseif ($monthCitas): ?>
                                                    <div class="attendance-dots">
                                                        <?php foreach ($monthCitas as $citaMes): ?>
                                                            <span class="day-dot <?= e($attendanceClass((string) $citaMes['estadoCita'])) ?>"><?= (int) date('j', strtotime((string) $citaMes['fechaCita'])) ?></span>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php foreach ($pacientes as $paciente): ?>
                            <?php foreach ($attendanceMonths as $month => $monthName): ?>
                                <?php $monthCitas = $attendanceByPatient[(int) $paciente['idPaciente']][$month] ?? []; ?>
                                <?php if (count($monthCitas) > 3): ?>
                                    <div class="appointment-modal" id="citas-mes-<?= (int) $paciente['idPaciente'] ?>-<?= (int) $month ?>">
                                        <a class="appointment-backdrop" href="#"></a>
                                        <section class="appointment-detail-card attendance-modal-card" role="dialog" aria-modal="true">
                                            <a class="modal-close" href="#">×</a>
                                            <h3>CITAS</h3>
                                            <div class="attendance-modal-dots">
                                                <?php foreach ($monthCitas as $citaMes): ?>
                                                    <span class="day-dot <?= e($attendanceClass((string) $citaMes['estadoCita'])) ?>"><?= (int) date('j', strtotime((string) $citaMes['fechaCita'])) ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        </section>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($view === 'inventario'): ?>
                <section class="module-page inventory-page">
                    <div class="inventory-subnav">
                        <a class="<?= $inventoryTab === 'insumos' ? 'active' : '' ?>" href="?view=inventario&inventory_tab=insumos">Insumos</a>
                        <a class="<?= $inventoryTab === 'requerimientos' ? 'active' : '' ?>" href="?view=inventario&inventory_tab=requerimientos">Requerimiento de abastecimiento</a>
                    </div>
                    <?php if ($inventoryTab === 'insumos'): ?>
                        <div class="inventory-toolbar">
                            <div class="inventory-filters">
                                <label>Categoria<select><option>Ver todos</option></select></label>
                                <label>Unidad<select><option>Ver todos</option></select></label>
                            </div>
                            <div class="inventory-actions"><a class="new-income" href="#nuevo-insumo">Nuevo insumo</a><a class="new-income secondary" href="#nueva-categoria-insumo">Nueva categoria</a><label class="attendance-search"><input placeholder="Nombre, categoria, unidad..."><i class="fa-solid fa-magnifying-glass"></i></label><button class="attendance-more" type="button"><i class="fa-solid fa-ellipsis-vertical"></i></button></div>
                        </div>
                        <div class="inventory-card">
                            <table class="inventory-table"><thead><tr><th>Insumo</th><th>Categoria</th><th>Unidad</th><th>Stock</th><th>Minimo</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
                                <?php foreach ($inventario as $item): ?>
                                    <?php $activo = (int) $item['estado'] === 1; ?>
                                    <tr class="<?= $activo ? '' : 'inactive-row' ?>"><td><?= e($item['nombre']) ?></td><td><?= e($item['categoria']) ?></td><td><?= e($item['unidadMedida']) ?></td><td class="<?= (int) $item['stockActual'] <= (int) $item['stockMinimo'] ? 'low-stock' : '' ?>"><?= (int) $item['stockActual'] ?></td><td><?= (int) $item['stockMinimo'] ?></td><td><span class="inventory-state <?= $activo ? 'active' : 'inactive' ?>"><?= $activo ? 'Activado' : 'Desactivado' ?></span></td><td><details class="row-actions"><summary><i class="fa-solid fa-ellipsis-vertical"></i></summary><div><a href="#editar-insumo-<?= (int) $item['idInsumo'] ?>"><i class="fa-regular fa-pen-to-square"></i> Editar insumo</a><?php if ($activo): ?><a href="#desactivar-insumo-<?= (int) $item['idInsumo'] ?>"><i class="fa-solid fa-ban"></i> Desactivar insumo</a><?php else: ?><a href="#activar-insumo-<?= (int) $item['idInsumo'] ?>"><i class="fa-solid fa-circle-check"></i> Activar insumo</a><?php endif; ?><a class="danger" href="#eliminar-insumo-<?= (int) $item['idInsumo'] ?>"><i class="fa-regular fa-trash-can"></i> Eliminar insumo</a></div></details></td></tr>
                                <?php endforeach; ?>
                                <?php if (!$inventario): ?><tr><td colspan="7" class="empty-finance">No se encontro ningun insumo.</td></tr><?php endif; ?>
                            </tbody></table>
                        </div>
                        <?php foreach ($inventario as $item): ?>
                            <div class="appointment-modal" id="editar-insumo-<?= (int) $item['idInsumo'] ?>">
                                <a class="appointment-backdrop" href="#"></a>
                                <section class="appointment-detail-card supply-card" role="dialog" aria-modal="true">
                                    <a class="modal-close" href="#">×</a>
                                    <h2>Editar insumo</h2>
                                    <form method="post" class="supply-form">
                                        <input type="hidden" name="accion" value="editar_insumo">
                                        <input type="hidden" name="idInsumo" value="<?= (int) $item['idInsumo'] ?>">
                                        <div class="supply-grid">
                                            <label>Categoria
                                                <select name="categoria" required>
                                                    <?php foreach ($categoriasInsumo as $categoriaInsumo): ?>
                                                        <option value="<?= e($categoriaInsumo['nombre']) ?>" <?= $item['categoria'] === $categoriaInsumo['nombre'] ? 'selected' : '' ?>><?= e($categoriaInsumo['nombre']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label>Unidad de medida
                                                <select name="unidadMedida" required>
                                                    <?php foreach (['Botella','Caja','Centimetro','Envase','Frasco','Galón','Gramos','Kilogramos','Libra','Litros','Láminas','Metro','Mililitros','Milimetros','Paquete','Pares','Pieza','Unidad'] as $unidad): ?>
                                                        <option value="<?= e($unidad) ?>" <?= $item['unidadMedida'] === $unidad ? 'selected' : '' ?>><?= e($unidad) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label class="wide-field">Nombre<input name="nombre" required value="<?= e($item['nombre']) ?>"></label>
                                            <label>Stock actual<input type="number" min="0" name="stockActual" value="<?= (int) $item['stockActual'] ?>" required></label>
                                            <label>Stock minimo<input type="number" min="0" name="stockMinimo" value="<?= (int) $item['stockMinimo'] ?>" required></label>
                                        </div>
                                        <div class="income-actions"><a class="outline-action cancel-modal" href="#">Cancelar</a><button class="save-action" type="submit">Guardar cambios</button></div>
                                    </form>
                                </section>
                            </div>
                            <div class="appointment-modal" id="desactivar-insumo-<?= (int) $item['idInsumo'] ?>">
                                <a class="appointment-backdrop" href="#"></a>
                                <section class="appointment-detail-card confirm-card" role="dialog" aria-modal="true">
                                    <a class="modal-close" href="#">×</a>
                                    <i class="fa-solid fa-ban confirm-icon warning"></i>
                                    <h3>Desactivar insumo</h3>
                                    <p>¿Estas seguro que deseas desactivar el insumo <?= e($item['nombre']) ?>?</p>
                                    <form method="post" class="appointment-actions">
                                        <input type="hidden" name="accion" value="desactivar_insumo">
                                        <input type="hidden" name="idInsumo" value="<?= (int) $item['idInsumo'] ?>">
                                        <a class="outline-action cancel-modal" href="#">Cancelar</a>
                                        <button class="save-action" type="submit">Desactivar</button>
                                    </form>
                                </section>
                            </div>
                            <div class="appointment-modal" id="activar-insumo-<?= (int) $item['idInsumo'] ?>">
                                <a class="appointment-backdrop" href="#"></a>
                                <section class="appointment-detail-card confirm-card" role="dialog" aria-modal="true">
                                    <a class="modal-close" href="#">×</a>
                                    <i class="fa-solid fa-circle-check confirm-icon success"></i>
                                    <h3>Activar insumo</h3>
                                    <p>¿Estas seguro que deseas activar el insumo <?= e($item['nombre']) ?>?</p>
                                    <form method="post" class="appointment-actions">
                                        <input type="hidden" name="accion" value="activar_insumo">
                                        <input type="hidden" name="idInsumo" value="<?= (int) $item['idInsumo'] ?>">
                                        <a class="outline-action cancel-modal" href="#">Cancelar</a>
                                        <button class="save-action" type="submit">Activar</button>
                                    </form>
                                </section>
                            </div>
                            <div class="appointment-modal" id="eliminar-insumo-<?= (int) $item['idInsumo'] ?>">
                                <a class="appointment-backdrop" href="#"></a>
                                <section class="appointment-detail-card confirm-card" role="dialog" aria-modal="true">
                                    <a class="modal-close" href="#">×</a>
                                    <i class="fa-solid fa-triangle-exclamation confirm-icon danger"></i>
                                    <h3>Eliminar insumo</h3>
                                    <p>¿Estas seguro que deseas eliminar el insumo <?= e($item['nombre']) ?>? Esta accion no se podra deshacer.</p>
                                    <form method="post" class="appointment-actions">
                                        <input type="hidden" name="accion" value="eliminar_insumo">
                                        <input type="hidden" name="idInsumo" value="<?= (int) $item['idInsumo'] ?>">
                                        <a class="outline-action cancel-modal" href="#">Cancelar</a>
                                        <button class="save-action danger-save" type="submit">Eliminar</button>
                                    </form>
                                </section>
                            </div>
                        <?php endforeach; ?>
                        <div class="appointment-modal" id="nuevo-insumo">
                            <a class="appointment-backdrop" href="#"></a>
                            <section class="appointment-detail-card supply-card" role="dialog" aria-modal="true">
                                <a class="modal-close" href="#">×</a>
                                <h2>Nuevo insumo</h2>
                                <form method="post" class="supply-form">
                                    <input type="hidden" name="accion" value="crear_insumo">
                                    <div class="supply-grid">
                                        <label>Categoria
                                            <select name="categoria" required>
                                                <option value="">Seleccionar</option>
                                                <?php foreach ($categoriasInsumo as $categoriaInsumo): ?>
                                                    <option value="<?= e($categoriaInsumo['nombre']) ?>"><?= e($categoriaInsumo['nombre']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                        <label>Unidad de medida
                                            <select name="unidadMedida" required>
                                                <?php foreach (['Botella','Caja','Centimetro','Envase','Frasco','Galón','Gramos','Kilogramos','Libra','Litros','Láminas','Metro','Mililitros','Milimetros','Paquete','Pares','Pieza','Unidad'] as $unidad): ?>
                                                    <option value="<?= e($unidad) ?>"><?= e($unidad) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                        <label class="wide-field">Nombre<input name="nombre" required></label>
                                        <label>Stock actual<input type="number" min="0" name="stockActual" value="0" required></label>
                                        <label>Stock minimo<input type="number" min="0" name="stockMinimo" value="0" required></label>
                                    </div>
                                    <div class="income-actions"><a class="outline-action cancel-modal" href="#">Cancelar</a><button class="save-action" type="submit">Confirmar</button></div>
                                </form>
                            </section>
                        </div>
                        <div class="appointment-modal" id="nueva-categoria-insumo">
                            <a class="appointment-backdrop" href="#"></a>
                            <section class="appointment-detail-card supply-card category-card" role="dialog" aria-modal="true">
                                <a class="modal-close" href="#">×</a>
                                <h2>Nueva categoria</h2>
                                <form method="post" class="supply-form">
                                    <input type="hidden" name="accion" value="crear_categoria_insumo">
                                    <div class="supply-grid one-column">
                                        <label>Nombre de categoria<input name="nombreCategoria" placeholder="Ej. Materiales de restauracion" required></label>
                                    </div>
                                    <div class="income-actions"><a class="outline-action cancel-modal" href="#">Cancelar</a><button class="save-action" type="submit">Confirmar</button></div>
                                </form>
                            </section>
                        </div>
                    <?php else: ?>
                        <div class="inventory-toolbar">
                            <div class="inventory-headline"><h1>Requerimientos</h1><p><?= count($requerimientos) ?> solicitudes</p></div>
                            <div class="inventory-actions"><a class="new-income" href="#nuevo-requerimiento">Nuevo requerimiento</a><label class="attendance-search"><input placeholder="Buscar requerimiento"><i class="fa-solid fa-magnifying-glass"></i></label><button class="attendance-more" type="button"><i class="fa-solid fa-ellipsis-vertical"></i></button></div>
                        </div>
                        <div class="inventory-card">
                            <table class="inventory-table"><thead><tr><th>Fecha</th><th>Personal</th><th>Motivo</th><th>Items</th><th>Cantidad</th><th>Estado</th><th>Observacion</th><th>Acciones</th></tr></thead><tbody>
                                <?php foreach ($requerimientos as $req): ?>
                                    <tr><td><?= shortDate($req['fechaSolicitud'] ?? null) ?></td><td><?= e($req['personal']) ?></td><td><?= e($req['motivo']) ?></td><td><?= (int) $req['items'] ?></td><td><?= (int) $req['cantidadTotal'] ?></td><td><?= e($req['estadoRequerimiento']) ?></td><td><?= e($req['observacion'] ?: '-') ?></td><td><details class="row-actions"><summary><i class="fa-solid fa-ellipsis-vertical"></i></summary><div><a href="#editar-requerimiento-<?= (int) $req['idRequerimiento'] ?>"><i class="fa-regular fa-pen-to-square"></i> Editar requerimiento</a><a class="danger" href="#eliminar-requerimiento-<?= (int) $req['idRequerimiento'] ?>"><i class="fa-regular fa-trash-can"></i> Eliminar requerimiento</a></div></details></td></tr>
                                <?php endforeach; ?>
                                <?php if (!$requerimientos): ?><tr><td colspan="8" class="empty-finance">No hay requerimientos de abastecimiento registrados.</td></tr><?php endif; ?>
                            </tbody></table>
                        </div>
                        <?php foreach ($requerimientos as $req): ?>
                            <div class="appointment-modal" id="editar-requerimiento-<?= (int) $req['idRequerimiento'] ?>">
                                <a class="appointment-backdrop" href="#"></a>
                                <section class="appointment-detail-card supply-card request-card-modal" role="dialog" aria-modal="true">
                                    <a class="modal-close" href="#">×</a>
                                    <h2>Editar requerimiento</h2>
                                    <form method="post" class="supply-form">
                                        <input type="hidden" name="accion" value="editar_requerimiento">
                                        <input type="hidden" name="idRequerimiento" value="<?= (int) $req['idRequerimiento'] ?>">
                                        <input type="hidden" name="idDetalleRequerimiento" value="<?= (int) ($req['idDetalleRequerimiento'] ?? 0) ?>">
                                        <div class="supply-grid">
                                            <label>Fecha solicitud<input type="date" name="fechaSolicitud" value="<?= e($req['fechaSolicitud'] ?? date('Y-m-d')) ?>" required></label>
                                            <label>Motivo<input name="motivo" value="<?= e($req['motivo']) ?>" required></label>
                                            <label class="wide-field">Observacion<textarea name="observacion" rows="3"><?= e($req['observacion'] ?: '') ?></textarea></label>
                                        </div>
                                        <div class="requirement-detail-box">
                                            <h3>Detalle del requerimiento</h3>
                                            <div class="supply-grid">
                                                <label>Insumo
                                                    <select name="idInsumo" required>
                                                        <?php foreach ($inventario as $item): ?>
                                                            <option value="<?= (int) $item['idInsumo'] ?>" <?= (int) ($req['idInsumo'] ?? 0) === (int) $item['idInsumo'] ? 'selected' : '' ?>><?= e($item['nombre']) ?> · Stock <?= (int) $item['stockActual'] ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </label>
                                                <label>Cantidad solicitada<input type="number" min="1" name="cantidadSolicitada" value="<?= (int) ($req['cantidadSolicitada'] ?? 1) ?>" required></label>
                                                <label>Prioridad
                                                    <select name="prioridad" required>
                                                        <?php foreach (['Baja', 'Media', 'Alta', 'Urgente'] as $priority): ?>
                                                            <option value="<?= e($priority) ?>" <?= ($req['prioridad'] ?? '') === $priority ? 'selected' : '' ?>><?= e($priority) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </label>
                                                <label>Observacion detalle<input name="observacionDetalle" value="<?= e($req['observacionDetalle'] ?: '') ?>"></label>
                                            </div>
                                        </div>
                                        <div class="income-actions"><a class="outline-action cancel-modal" href="#">Cancelar</a><button class="save-action" type="submit">Guardar</button></div>
                                    </form>
                                </section>
                            </div>
                            <div class="appointment-modal" id="eliminar-requerimiento-<?= (int) $req['idRequerimiento'] ?>">
                                <a class="appointment-backdrop" href="#"></a>
                                <section class="appointment-detail-card confirm-card" role="dialog" aria-modal="true">
                                    <a class="modal-close" href="#">×</a>
                                    <i class="fa-solid fa-triangle-exclamation confirm-icon danger"></i>
                                    <h3>Eliminar requerimiento</h3>
                                    <p>¿Estas seguro que deseas eliminar este requerimiento? Esta accion no se podra deshacer.</p>
                                    <form method="post" class="appointment-actions">
                                        <input type="hidden" name="accion" value="eliminar_requerimiento">
                                        <input type="hidden" name="idRequerimiento" value="<?= (int) $req['idRequerimiento'] ?>">
                                        <a class="outline-action cancel-modal" href="#">Cancelar</a>
                                        <button class="save-action danger-save" type="submit">Eliminar</button>
                                    </form>
                                </section>
                            </div>
                        <?php endforeach; ?>
                        <div class="appointment-modal" id="nuevo-requerimiento">
                            <a class="appointment-backdrop" href="#"></a>
                            <section class="appointment-detail-card supply-card request-card-modal" role="dialog" aria-modal="true">
                                <a class="modal-close" href="#">×</a>
                                <h2>Nuevo requerimiento</h2>
                                <form method="post" class="supply-form">
                                    <input type="hidden" name="accion" value="crear_requerimiento">
                                    <div class="supply-grid">
                                        <label>Fecha solicitud<input type="date" name="fechaSolicitud" value="<?= e(date('Y-m-d')) ?>" required></label>
                                        <label>Motivo<input name="motivo" placeholder="Ej. Reposicion de insumos" required></label>
                                        <label class="wide-field">Observacion<textarea name="observacion" rows="3" placeholder="Observacion general del requerimiento"></textarea></label>
                                    </div>
                                    <div class="requirement-detail-box">
                                        <h3>Detalle del requerimiento</h3>
                                        <div class="supply-grid">
                                            <label>Insumo
                                                <select name="idInsumo" required>
                                                    <option value="">Seleccionar</option>
                                                    <?php foreach ($inventario as $item): ?>
                                                        <option value="<?= (int) $item['idInsumo'] ?>"><?= e($item['nombre']) ?> · Stock <?= (int) $item['stockActual'] ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label>Cantidad solicitada<input type="number" min="1" name="cantidadSolicitada" value="1" required></label>
                                            <label>Prioridad
                                                <select name="prioridad" required><option>Baja</option><option selected>Media</option><option>Alta</option><option>Urgente</option></select>
                                            </label>
                                            <label>Observacion detalle<input name="observacionDetalle" placeholder="Detalle opcional"></label>
                                        </div>
                                    </div>
                                    <div class="income-actions"><a class="outline-action cancel-modal" href="#">Cancelar</a><button class="save-action" type="submit">Confirmar</button></div>
                                </form>
                            </section>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($view === 'finanzas'): ?>
                <section class="module-page finance-page">
                    <div class="finance-subnav">
                        <a class="<?= $financeTab === 'ingresos' ? 'active' : '' ?>" href="?view=finanzas&finance_tab=ingresos">Ingresos</a>
                        <a class="<?= $financeTab === 'pagos_pendientes' ? 'active' : '' ?>" href="?view=finanzas&finance_tab=pagos_pendientes">Pagos pendientes</a>
                        <a class="<?= $financeTab === 'planes_pago' ? 'active' : '' ?>" href="?view=finanzas&finance_tab=planes_pago">Planes de pago</a>
                    </div>
                    <?php if ($financeTab === 'ingresos'): ?>
                    <div class="finance-summary"><span>Ingreso</span><strong>S/ <?= number_format($ingresoTotal, 2) ?></strong></div>
                    <div class="finance-toolbar">
                        <div class="finance-date-nav">
                            <a href="?view=finanzas&fecha=<?= e($financePrevDate) ?>"><i class="fa-solid fa-chevron-left"></i></a>
                            <i class="fa-regular fa-calendar-days"></i>
                            <a class="<?= $financeDate >= $financeToday ? 'disabled' : '' ?>" href="?view=finanzas&fecha=<?= e($financeNextDate) ?>"><i class="fa-solid fa-chevron-right"></i></a>
                            <a class="today-btn" href="?view=finanzas&fecha=<?= e($financeToday) ?>">Hoy</a>
                            <strong><?= e(date('d M Y', strtotime($financeDate))) ?></strong>
                        </div>
                        <div class="finance-actions">
                            <label class="attendance-search"><input placeholder="Buscar paciente"><i class="fa-solid fa-magnifying-glass"></i></label>
                        </div>
                    </div>
                    <div class="finance-card">
                        <table class="finance-table"><thead><tr><th>Hora</th><th>Doctor</th><th>Paciente</th><th>Concepto</th><th>Medio de pago</th><th>Comentario</th><th>Monto</th><th>Estado</th><th>Imprimir</th></tr></thead><tbody>
                            <?php foreach ($ingresos as $ingreso): ?>
                                <tr><td><?= e(date('H:i', strtotime((string) $ingreso['fechaPago']))) ?></td><td><?= e($ingreso['doctor']) ?></td><td><?= e($ingreso['paciente']) ?></td><td><?= e($ingreso['concepto']) ?></td><td><?= e($ingreso['medioPago']) ?></td><td>-</td><td class="money-cell">S/ <?= number_format((float) $ingreso['montoPagado'], 2) ?></td><td><?= e($ingreso['estadoPago'] === 'Registrado' ? 'Cancelada' : $ingreso['estadoPago']) ?></td><td><button class="print-btn" type="button" title="Imprimir" data-ticket="<?= str_pad((string) $ingreso['idPago'], 7, '0', STR_PAD_LEFT) ?>" data-fecha="<?= e(date('d/m/Y', strtotime((string) $ingreso['fechaPago']))) ?>" data-hora="<?= e(date('h:i A', strtotime((string) $ingreso['fechaPago']))) ?>" data-paciente="<?= e($ingreso['paciente']) ?>" data-concepto="<?= e($ingreso['concepto']) ?>" data-monto="<?= number_format((float) $ingreso['montoPagado'], 2) ?>" data-medio="<?= e($ingreso['medioPago']) ?>" data-cajero="<?= e($_SESSION['usuario']['nombre']) ?>"><i class="fa-solid fa-print"></i></button></td></tr>
                            <?php endforeach; ?>
                            <?php if (!$ingresos): ?>
                                <tr><td colspan="9" class="empty-finance">No hay ingresos registrados para esta fecha.</td></tr>
                            <?php endif; ?>
                        </tbody></table>
                    </div>
                    <div class="appointment-modal" id="nuevo-ingreso">
                        <a class="appointment-backdrop" href="#"></a>
                        <section class="appointment-detail-card income-card" role="dialog" aria-modal="true">
                            <a class="modal-close" href="#">×</a>
                            <h2>Nuevo ingreso</h2>
                            <form method="post" class="income-form">
                                <input type="hidden" name="accion" value="registrar_ingreso">
                                <input type="hidden" name="concepto" class="income-concept" value="">
                                <div class="income-grid">
                                    <label>Paciente
                                        <select name="idPaciente" required>
                                            <option value="">Buscar</option>
                                            <?php foreach ($pacientesForm as $pacienteForm): ?>
                                                <option value="<?= (int) $pacienteForm['idPaciente'] ?>"><?= e($pacienteForm['nombres'] . ' ' . $pacienteForm['apellidos'] . ' - ' . $pacienteForm['nroDocumento']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label>Doctor relacionado a la venta
                                        <select name="idPersonal">
                                            <option value="">Sin asignar</option>
                                            <?php foreach ($personalForm as $personal): ?>
                                                <option value="<?= (int) $personal['idPersonal'] ?>"><?= e($personal['nombres'] . ' ' . $personal['apellidos'] . ' - ' . $personal['cargo']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                </div>
                                <div class="income-items">
                                    <div class="income-head"><span>Item</span><span>Cantidad</span><span>Precio Unit.</span><span>Subtotal</span></div>
                                    <div class="income-selected">
                                        <span class="item-name">-</span>
                                        <input name="cantidad" class="income-qty" type="number" min="1" value="1">
                                        <input name="precioUnitario" class="income-price" type="number" step="0.01" min="0" value="0.00">
                                        <strong class="income-subtotal">S/ 0.00</strong>
                                    </div>
                                    <div class="income-total"><span>Total:</span><strong>S/ 0.00</strong></div>
                                </div>
                                <div class="income-picker">
                                    <label>Tipo
                                        <select class="income-type">
                                            <option value="Servicios">Servicios</option>
                                            <option value="Adelanto de cita">Adelanto de cita</option>
                                            <option value="Otros">Otros</option>
                                        </select>
                                    </label>
                                    <label class="income-service-field">Selecciona item
                                        <select name="idServicio" class="income-service">
                                            <option value="" data-price="0">Seleccionar</option>
                                            <?php foreach ($serviciosForm as $servicioForm): ?>
                                                <option value="<?= (int) $servicioForm['idServicio'] ?>" data-price="<?= e((string) $servicioForm['precioBase']) ?>"><?= e($servicioForm['nombre']) ?> · S/ <?= number_format((float) $servicioForm['precioBase'], 2) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label class="income-advance-field is-hidden">Monto inicial
                                        <input class="income-advance" type="number" step="0.01" min="0" placeholder="Ingrese monto inicial">
                                    </label>
                                </div>
                                <div class="income-grid">
                                    <label>Comprobante
                                        <select name="tipoComprobante"><option>Boleta</option><option>Factura</option><option>Recibo</option><option>Otro</option></select>
                                    </label>
                                    <label>Medio de pago
                                        <select name="medioPago"><option>Efectivo</option><option>Tarjeta</option><option>Yape</option><option>Plin</option><option>Transferencia</option></select>
                                    </label>
                                </div>
                                <label>Nota administrativa<textarea name="notaAdministrativa" rows="3" placeholder="Escribe aqui..."></textarea></label>
                                <div class="income-actions"><a class="outline-action cancel-modal" href="#">Cancelar</a><button class="save-action" type="submit">Confirmar</button></div>
                            </form>
                        </section>
                    </div>
                    <?php elseif ($financeTab === 'pagos_pendientes'): ?>
                        <div class="payment-follow-head">
                            <div>
                                <h1>Pagos pendientes</h1>
                                <p><?= count($pagosPendientes) ?> deudas por cobrar</p>
                            </div>
                            <div class="payment-follow-actions">
                                <label class="attendance-search"><input placeholder="Buscar paciente, cita o servicio"><i class="fa-solid fa-magnifying-glass"></i></label>
                            </div>
                        </div>
                        <div class="finance-card payment-follow-card">
                            <table class="finance-table"><thead><tr><th>Paciente</th><th>Cita / servicio</th><th>Fecha cita</th><th>Total</th><th>Pagado</th><th>Saldo</th><th>Registrar pago</th></tr></thead><tbody>
                                <?php foreach ($pagosPendientes as $pendiente): ?>
                                    <?php $montoPagado = (float) $pendiente['montoPagado']; ?>
                                    <tr><td><?= e($pendiente['paciente']) ?></td><td><?= e($pendiente['concepto']) ?></td><td><?= $pendiente['fechaCita'] ? e(shortDate($pendiente['fechaCita']) . ' ' . substr((string) $pendiente['horaInicio'], 0, 5)) : e(shortDate($pendiente['fechaRegistro'])) ?></td><td>S/ <?= number_format((float) $pendiente['montoTotal'], 2) ?></td><td>S/ <?= number_format($montoPagado, 2) ?></td><td class="money-cell">S/ <?= number_format((float) $pendiente['saldoPendiente'], 2) ?></td><td><?php if ((int) $pendiente['planesPago'] > 0): ?><a class="pay-pending-btn" href="#cuotas-plan-<?= (int) $pendiente['idPlanPago'] ?>">Ver cuotas</a><?php else: ?><a class="pay-pending-btn" href="#pago-pendiente-<?= (int) $pendiente['idCuenta'] ?>">Registrar pago</a><?php endif; ?></td></tr>
                                <?php endforeach; ?>
                                <?php if (!$pagosPendientes): ?>
                                    <tr><td colspan="7" class="empty-finance">No hay pagos pendientes.</td></tr>
                                <?php endif; ?>
                            </tbody></table>
                        </div>
                        <?php foreach ($pagosPendientes as $pendiente): ?>
                            <div class="appointment-modal" id="pago-pendiente-<?= (int) $pendiente['idCuenta'] ?>">
                                <a class="appointment-backdrop" href="#"></a>
                                <section class="appointment-detail-card payment-schedule-card" role="dialog" aria-modal="true">
                                    <a class="modal-close" href="#">×</a>
                                    <h2>Registrar pago pendiente</h2>
                                    <form method="post" class="payment-schedule-form">
                                        <input type="hidden" name="accion" value="registrar_pago_pendiente">
                                        <input type="hidden" name="idCuenta" value="<?= (int) $pendiente['idCuenta'] ?>">
                                        <div class="pending-payment-summary">
                                            <div class="summary-main">
                                                <span>Paciente</span>
                                                <strong><?= e($pendiente['paciente']) ?></strong>
                                            </div>
                                            <div class="summary-main">
                                                <span>Cita / servicio</span>
                                                <strong><?= e($pendiente['concepto']) ?></strong>
                                            </div>
                                            <div><span>Fecha cita</span><strong><?= $pendiente['fechaCita'] ? e(shortDate($pendiente['fechaCita']) . ' ' . substr((string) $pendiente['horaInicio'], 0, 5)) : e(shortDate($pendiente['fechaRegistro'])) ?></strong></div>
                                            <div><span>Total</span><strong>S/ <?= number_format((float) $pendiente['montoTotal'], 2) ?></strong></div>
                                            <div><span>Pagado</span><strong>S/ <?= number_format((float) $pendiente['montoPagado'], 2) ?></strong></div>
                                            <div class="summary-balance"><span>Saldo pendiente</span><strong>S/ <?= number_format((float) $pendiente['saldoPendiente'], 2) ?></strong></div>
                                        </div>
                                        <div class="payment-schedule-grid">
                                            <label>Monto a pagar<input type="number" step="0.01" min="0.01" max="<?= e(number_format((float) $pendiente['saldoPendiente'], 2, '.', '')) ?>" name="montoPagado" value="<?= e(number_format((float) $pendiente['saldoPendiente'], 2, '.', '')) ?>" required></label>
                                            <label>Medio de pago<select name="medioPago"><option>Efectivo</option><option>Tarjeta</option><option>Yape</option><option>Plin</option><option>Transferencia</option></select></label>
                                            <label>Comprobante<select name="tipoComprobante"><option>Boleta</option><option>Factura</option><option>Recibo</option><option>Otro</option></select></label>
                                        </div>
                                        <label>Nota administrativa<textarea name="notaAdministrativa" rows="3" placeholder="Ej. pago total de la cita, adelanto o cancelacion de saldo"></textarea></label>
                                        <div class="income-actions"><a class="outline-action cancel-modal" href="#">Cancelar</a><button class="save-action" type="submit">Registrar pago</button></div>
                                    </form>
                                </section>
                            </div>
                        <?php endforeach; ?>
                        <?php foreach ($seguimientosPago as $seguimiento): ?>
                            <?php $planCuotas = planInstallments($seguimiento); ?>
                            <div class="appointment-modal" id="cuotas-plan-<?= (int) $seguimiento['idProgramacionPago'] ?>">
                                <a class="appointment-backdrop" href="#"></a>
                                <section class="appointment-detail-card payment-schedule-card installments-card" role="dialog" aria-modal="true">
                                    <a class="modal-close" href="#">×</a>
                                    <h2>Cuotas del plan</h2>
                                    <div class="pending-payment-summary">
                                        <div class="summary-main"><span>Paciente</span><strong><?= e($seguimiento['paciente']) ?></strong></div>
                                        <div class="summary-main"><span>Tratamiento / concepto</span><strong><?= e($seguimiento['concepto']) ?></strong></div>
                                        <div><span>Total</span><strong>S/ <?= number_format((float) $seguimiento['montoTotal'], 2) ?></strong></div>
                                        <div><span>Saldo pendiente</span><strong>S/ <?= number_format((float) $seguimiento['saldoPendiente'], 2) ?></strong></div>
                                        <div><span>Monto cuota</span><strong>S/ <?= number_format((float) $seguimiento['montoCuota'], 2) ?></strong></div>
                                        <div><span>Nro. cuotas</span><strong><?= (int) $seguimiento['numeroCuotas'] ?></strong></div>
                                    </div>
                                    <div class="installments-list">
                                        <?php foreach ($planCuotas as $cuota): ?>
                                            <article class="installment-row">
                                                <div><span>Cuota</span><strong><?= (int) $cuota['number'] ?> de <?= (int) $seguimiento['numeroCuotas'] ?></strong></div>
                                                <div><span>Vence</span><strong><?= shortDate($cuota['dueDate']) ?></strong></div>
                                                <div><span>Monto</span><strong>S/ <?= number_format((float) $cuota['amount'], 2) ?></strong></div>
                                                <div><span>Estado</span><strong><?= e($cuota['status']) ?></strong></div>
                                                <?php if ((float) $cuota['pending'] > 0): ?>
                                                    <details class="installment-payment">
                                                        <summary class="pay-pending-btn">Pagar cuota</summary>
                                                        <form method="post" class="installment-payment-form">
                                                            <input type="hidden" name="accion" value="registrar_pago_pendiente">
                                                            <input type="hidden" name="idCuenta" value="<?= (int) $seguimiento['idCuenta'] ?>">
                                                            <input type="hidden" name="montoPagado" value="<?= e(number_format((float) $cuota['pending'], 2, '.', '')) ?>">
                                                            <input type="hidden" name="conceptoPago" value="Cuota <?= (int) $cuota['number'] ?> - <?= e($seguimiento['concepto']) ?>">
                                                            <label>Medio de pago<select name="medioPago"><option>Efectivo</option><option>Tarjeta</option><option>Yape</option><option>Plin</option><option>Transferencia</option></select></label>
                                                            <label>Comprobante<select name="tipoComprobante"><option>Boleta</option><option>Factura</option><option>Recibo</option><option>Otro</option></select></label>
                                                            <label class="wide-field">Nota<textarea name="notaAdministrativa" rows="2" placeholder="Detalle opcional del pago"></textarea></label>
                                                            <button class="save-action" type="submit">Confirmar pago</button>
                                                        </form>
                                                    </details>
                                                <?php else: ?>
                                                    <span class="installment-paid">Pagada</span>
                                                <?php endif; ?>
                                            </article>
                                        <?php endforeach; ?>
                                    </div>
                                </section>
                            </div>
                        <?php endforeach; ?>
                    <?php elseif ($financeTab === 'planes_pago'): ?>
                        <div class="payment-follow-head">
                            <div>
                                <h1>Planes de pago</h1>
                                <p><?= count($seguimientosPago) ?> planes registrados</p>
                            </div>
                            <div class="payment-follow-actions">
                                <a class="new-income" href="#nuevo-seguimiento-pago">Nuevo plan de pago</a>
                                <label class="attendance-search"><input placeholder="Buscar paciente o concepto"><i class="fa-solid fa-magnifying-glass"></i></label>
                            </div>
                        </div>
                        <div class="finance-card payment-follow-card">
                            <table class="finance-table"><thead><tr><th>Paciente</th><th>Tratamiento / concepto</th><th>Saldo pendiente</th><th>Fecha inicio</th><th>Proximo pago</th><th>Cuota</th><th>Nro. cuotas</th><th>Cuotas</th></tr></thead><tbody>
                                <?php foreach ($seguimientosPago as $seguimiento): ?>
                                    <tr><td><?= e($seguimiento['paciente']) ?></td><td><?= e($seguimiento['concepto']) ?></td><td>S/ <?= number_format((float) $seguimiento['saldoPendiente'], 2) ?></td><td><?= shortDate($seguimiento['fechaInicio'] ?? null) ?></td><td><?= shortDate($seguimiento['fechaProximoPago'] ?? null) ?></td><td class="money-cell">S/ <?= number_format((float) $seguimiento['montoCuota'], 2) ?></td><td><?= (int) $seguimiento['numeroCuotas'] ?></td><td><a class="pay-pending-btn" href="#cuotas-plan-<?= (int) $seguimiento['idProgramacionPago'] ?>">Ver cuotas</a></td></tr>
                                <?php endforeach; ?>
                                <?php if (!$seguimientosPago): ?>
                                    <tr><td colspan="8" class="empty-finance">No hay planes de pago registrados.</td></tr>
                                <?php endif; ?>
                            </tbody></table>
                        </div>
                        <div class="appointment-modal" id="nuevo-seguimiento-pago">
                            <a class="appointment-backdrop" href="#"></a>
                            <section class="appointment-detail-card payment-schedule-card" role="dialog" aria-modal="true">
                                <a class="modal-close" href="#">×</a>
                                <h2>Nuevo plan de pago</h2>
                                <form method="post" class="payment-schedule-form">
                                    <input type="hidden" name="accion" value="programar_seguimiento_pago">
                                    <label>Seleccionar deuda pendiente
                                        <select name="idCuenta" class="payment-account-select" required>
                                            <option value="" data-patient="" data-concept="" data-balance="0">Seleccionar paciente y tratamiento</option>
                                            <?php foreach ($cuentasSeguimiento as $cuentaSeguimiento): ?>
                                                <option value="<?= (int) $cuentaSeguimiento['idCuenta'] ?>" data-patient="<?= e($cuentaSeguimiento['paciente']) ?>" data-concept="<?= e($cuentaSeguimiento['concepto']) ?>" data-balance="<?= e(number_format((float) $cuentaSeguimiento['saldoPendiente'], 2, '.', '')) ?>"><?= e($cuentaSeguimiento['paciente']) ?> · <?= e($cuentaSeguimiento['concepto']) ?> · Saldo S/ <?= number_format((float) $cuentaSeguimiento['saldoPendiente'], 2) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <div class="payment-selected-details payment-schedule-grid" aria-hidden="true">
                                        <label>Paciente<input class="payment-patient" readonly value=""></label>
                                        <label>Tratamiento / concepto<input class="payment-concept" readonly value=""></label>
                                        <label>Saldo editable<input class="payment-balance" type="number" step="0.01" min="0" name="saldoPendiente" value="0.00" required></label>
                                    </div>
                                    <div class="payment-schedule-grid">
                                        <label>Fecha inicio<input type="date" name="fechaInicio" value="<?= e(date('Y-m-d')) ?>" required></label>
                                        <label>Proximo pago<input type="date" name="fechaProximoPago" value="<?= e(date('Y-m-d', strtotime('+7 days'))) ?>" required></label>
                                        <label>Monto cuota<input class="payment-installment" type="number" step="0.01" min="0" name="montoCuota" placeholder="Ej. 200.00" required></label>
                                        <label>Numero de cuotas<input class="payment-installment-count" type="number" min="1" name="numeroCuotas" value="2" required></label>
                                    </div>
                                    <div class="income-actions"><a class="outline-action cancel-modal" href="#">Cancelar</a><button class="save-action" type="submit">Crear plan</button></div>
                                </form>
                            </section>
                        </div>
                        <?php foreach ($seguimientosPago as $seguimiento): ?>
                            <?php $planCuotas = planInstallments($seguimiento); ?>
                            <div class="appointment-modal" id="cuotas-plan-<?= (int) $seguimiento['idProgramacionPago'] ?>">
                                <a class="appointment-backdrop" href="#"></a>
                                <section class="appointment-detail-card payment-schedule-card installments-card" role="dialog" aria-modal="true">
                                    <a class="modal-close" href="#">×</a>
                                    <h2>Cuotas del plan</h2>
                                    <div class="pending-payment-summary">
                                        <div class="summary-main"><span>Paciente</span><strong><?= e($seguimiento['paciente']) ?></strong></div>
                                        <div class="summary-main"><span>Tratamiento / concepto</span><strong><?= e($seguimiento['concepto']) ?></strong></div>
                                        <div><span>Total</span><strong>S/ <?= number_format((float) $seguimiento['montoTotal'], 2) ?></strong></div>
                                        <div><span>Saldo pendiente</span><strong>S/ <?= number_format((float) $seguimiento['saldoPendiente'], 2) ?></strong></div>
                                        <div><span>Monto cuota</span><strong>S/ <?= number_format((float) $seguimiento['montoCuota'], 2) ?></strong></div>
                                        <div><span>Nro. cuotas</span><strong><?= (int) $seguimiento['numeroCuotas'] ?></strong></div>
                                    </div>
                                    <div class="installments-list">
                                        <?php foreach ($planCuotas as $cuota): ?>
                                            <article class="installment-row">
                                                <div><span>Cuota</span><strong><?= (int) $cuota['number'] ?> de <?= (int) $seguimiento['numeroCuotas'] ?></strong></div>
                                                <div><span>Vence</span><strong><?= shortDate($cuota['dueDate']) ?></strong></div>
                                                <div><span>Monto</span><strong>S/ <?= number_format((float) $cuota['amount'], 2) ?></strong></div>
                                                <div><span>Estado</span><strong><?= e($cuota['status']) ?></strong></div>
                                                <?php if ((float) $cuota['pending'] > 0): ?>
                                                    <details class="installment-payment">
                                                        <summary class="pay-pending-btn">Pagar cuota</summary>
                                                        <form method="post" class="installment-payment-form">
                                                            <input type="hidden" name="accion" value="registrar_pago_pendiente">
                                                            <input type="hidden" name="idCuenta" value="<?= (int) $seguimiento['idCuenta'] ?>">
                                                            <input type="hidden" name="montoPagado" value="<?= e(number_format((float) $cuota['pending'], 2, '.', '')) ?>">
                                                            <input type="hidden" name="conceptoPago" value="Cuota <?= (int) $cuota['number'] ?> - <?= e($seguimiento['concepto']) ?>">
                                                            <label>Medio de pago<select name="medioPago"><option>Efectivo</option><option>Tarjeta</option><option>Yape</option><option>Plin</option><option>Transferencia</option></select></label>
                                                            <label>Comprobante<select name="tipoComprobante"><option>Boleta</option><option>Factura</option><option>Recibo</option><option>Otro</option></select></label>
                                                            <label class="wide-field">Nota<textarea name="notaAdministrativa" rows="2" placeholder="Detalle opcional del pago"></textarea></label>
                                                            <button class="save-action" type="submit">Confirmar pago</button>
                                                        </form>
                                                    </details>
                                                <?php else: ?>
                                                    <span class="installment-paid">Pagada</span>
                                                <?php endif; ?>
                                            </article>
                                        <?php endforeach; ?>
                                    </div>
                                </section>
                            </div>
                            <div class="appointment-modal" id="cuotas-cuenta-<?= (int) $seguimiento['idCuenta'] ?>">
                                <a class="appointment-backdrop" href="#cuotas-plan-<?= (int) $seguimiento['idProgramacionPago'] ?>"></a>
                                <section class="appointment-detail-card payment-schedule-card installments-card" role="dialog" aria-modal="true">
                                    <a class="modal-close" href="#">×</a>
                                    <h2>Cuotas del plan</h2>
                                    <div class="pending-payment-summary">
                                        <div class="summary-main"><span>Paciente</span><strong><?= e($seguimiento['paciente']) ?></strong></div>
                                        <div class="summary-main"><span>Tratamiento / concepto</span><strong><?= e($seguimiento['concepto']) ?></strong></div>
                                        <div><span>Total</span><strong>S/ <?= number_format((float) $seguimiento['montoTotal'], 2) ?></strong></div>
                                        <div><span>Saldo pendiente</span><strong>S/ <?= number_format((float) $seguimiento['saldoPendiente'], 2) ?></strong></div>
                                        <div><span>Monto cuota</span><strong>S/ <?= number_format((float) $seguimiento['montoCuota'], 2) ?></strong></div>
                                        <div><span>Nro. cuotas</span><strong><?= (int) $seguimiento['numeroCuotas'] ?></strong></div>
                                    </div>
                                    <div class="installments-list">
                                        <?php foreach ($planCuotas as $cuota): ?>
                                            <article class="installment-row">
                                                <div><span>Cuota</span><strong><?= (int) $cuota['number'] ?> de <?= (int) $seguimiento['numeroCuotas'] ?></strong></div>
                                                <div><span>Vence</span><strong><?= shortDate($cuota['dueDate']) ?></strong></div>
                                                <div><span>Monto</span><strong>S/ <?= number_format((float) $cuota['amount'], 2) ?></strong></div>
                                                <div><span>Estado</span><strong><?= e($cuota['status']) ?></strong></div>
                                                <?php if ((float) $cuota['pending'] > 0): ?>
                                                    <details class="installment-payment">
                                                        <summary class="pay-pending-btn">Pagar cuota</summary>
                                                        <form method="post" class="installment-payment-form">
                                                            <input type="hidden" name="accion" value="registrar_pago_pendiente">
                                                            <input type="hidden" name="idCuenta" value="<?= (int) $seguimiento['idCuenta'] ?>">
                                                            <input type="hidden" name="montoPagado" value="<?= e(number_format((float) $cuota['pending'], 2, '.', '')) ?>">
                                                            <input type="hidden" name="conceptoPago" value="Cuota <?= (int) $cuota['number'] ?> - <?= e($seguimiento['concepto']) ?>">
                                                            <label>Medio de pago<select name="medioPago"><option>Efectivo</option><option>Tarjeta</option><option>Yape</option><option>Plin</option><option>Transferencia</option></select></label>
                                                            <label>Comprobante<select name="tipoComprobante"><option>Boleta</option><option>Factura</option><option>Recibo</option><option>Otro</option></select></label>
                                                            <label class="wide-field">Nota<textarea name="notaAdministrativa" rows="2" placeholder="Detalle opcional del pago"></textarea></label>
                                                            <button class="save-action" type="submit">Confirmar pago</button>
                                                        </form>
                                                    </details>
                                                <?php else: ?>
                                                    <span class="installment-paid">Pagada</span>
                                                <?php endif; ?>
                                            </article>
                                        <?php endforeach; ?>
                                    </div>
                                </section>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($view === 'gerencia_pagos'): ?>
                <section class="module-page finance-page gerencia-page">
                    <div class="payment-follow-head">
                        <div>
                            <h1>Revisar control de pagos y comprobantes</h1>
                            <p>Seguimiento gerencial de pagos registrados y comprobantes emitidos.</p>
                        </div>
                        <div class="payment-follow-actions">
                            <label class="attendance-search"><input placeholder="Buscar paciente, comprobante o concepto"><i class="fa-solid fa-magnifying-glass"></i></label>
                        </div>
                    </div>
                    <div class="gerencia-kpis">
                        <div class="finance-summary"><span>Total revisado</span><strong>S/ <?= number_format($totalPagosComprobantes, 2) ?></strong></div>
                        <div class="finance-summary"><span>Comprobantes emitidos</span><strong><?= (int) $comprobantesEmitidos ?></strong></div>
                        <div class="finance-summary"><span>Sin comprobante</span><strong><?= (int) $comprobantesPendientes ?></strong></div>
                    </div>
                    <div class="finance-card payment-follow-card">
                        <table class="finance-table"><thead><tr><th>Fecha pago</th><th>Paciente</th><th>Concepto</th><th>Medio</th><th>Monto pago</th><th>Comprobante</th><th>Fecha emision</th><th>Estado</th><th>Nota</th></tr></thead><tbody>
                            <?php foreach ($pagosComprobantes as $pagoComprobante): ?>
                                <?php $comprobanteCodigo = trim((string) (($pagoComprobante['serie'] ?? '') . '-' . ($pagoComprobante['numero'] ?? '')), '-'); ?>
                                <tr><td><?= e(date('d/m/Y H:i', strtotime((string) $pagoComprobante['fechaPago']))) ?></td><td><?= e($pagoComprobante['paciente']) ?></td><td><?= e($pagoComprobante['comprobanteConcepto'] ?: $pagoComprobante['cuentaConcepto']) ?></td><td><?= e($pagoComprobante['medioPago']) ?></td><td class="money-cell">S/ <?= number_format((float) $pagoComprobante['montoPagado'], 2) ?></td><td><?= e(($pagoComprobante['tipoComprobante'] ?: 'Pendiente') . ($comprobanteCodigo !== '' ? ' ' . $comprobanteCodigo : '')) ?></td><td><?= $pagoComprobante['fechaEmision'] ? e(date('d/m/Y', strtotime((string) $pagoComprobante['fechaEmision']))) : '-' ?></td><td><span class="inventory-state <?= !empty($pagoComprobante['numero']) ? 'active' : 'inactive' ?>"><?= e($pagoComprobante['estadoComprobante'] ?: 'Pendiente') ?></span></td><td><?= e($pagoComprobante['notaAdministrativa'] ?: '-') ?></td></tr>
                            <?php endforeach; ?>
                            <?php if (!$pagosComprobantes): ?>
                                <tr><td colspan="9" class="empty-finance">No hay pagos registrados para revisar.</td></tr>
                            <?php endif; ?>
                        </tbody></table>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($view === 'gerencia_requerimientos'): ?>
                <span id="gerencia-req-top"></span>
                <section class="module-page inventory-page gerencia-page">
                    <div class="payment-follow-head">
                        <div>
                            <h1>Evaluar requerimiento de abastecimiento</h1>
                            <p>Solicitudes enviadas por Asistente Dental para aprobacion o rechazo de gerencia.</p>
                        </div>
                        <div class="payment-follow-actions">
                            <label class="attendance-search"><input placeholder="Buscar requerimiento"><i class="fa-solid fa-magnifying-glass"></i></label>
                        </div>
                    </div>
                    <div class="finance-card payment-follow-card">
                        <table class="finance-table"><thead><tr><th>Fecha</th><th>Solicitante</th><th>Motivo</th><th>Items</th><th>Cantidad</th><th>Prioridad</th><th>Estado</th><th>Observacion</th><th>Decision</th></tr></thead><tbody>
                            <?php foreach ($requerimientosGerencia as $req): ?>
                                <tr><td><?= shortDate($req['fechaSolicitud'] ?? null) ?></td><td><?= e($req['personal']) ?></td><td><?= e($req['motivo']) ?></td><td><?= (int) $req['items'] ?></td><td><?= (int) $req['cantidadTotal'] ?></td><td><?= e($req['prioridad'] ?: '-') ?></td><td><span class="inventory-state <?= $req['estadoRequerimiento'] === 'Aprobado' ? 'active' : ($req['estadoRequerimiento'] === 'Rechazado' ? 'inactive' : '') ?>"><?= e($req['estadoRequerimiento']) ?></span></td><td><?= e($req['observacion'] ?: '-') ?></td><td><?php if ($req['estadoRequerimiento'] === 'En Evaluacion'): ?><details class="row-actions gerencia-decision"><summary><i class="fa-solid fa-ellipsis-vertical"></i></summary><div><a href="#aprobar-requerimiento-<?= (int) $req['idRequerimiento'] ?>"><i class="fa-solid fa-check"></i> Aprobar requerimiento</a><a class="danger" href="#rechazar-requerimiento-<?= (int) $req['idRequerimiento'] ?>"><i class="fa-solid fa-xmark"></i> Rechazar requerimiento</a></div></details><?php else: ?>Evaluado<?php endif; ?></td></tr>
                            <?php endforeach; ?>
                            <?php if (!$requerimientosGerencia): ?>
                                <tr><td colspan="9" class="empty-finance">No hay requerimientos enviados por Asistente Dental.</td></tr>
                            <?php endif; ?>
                        </tbody></table>
                    </div>
                    <?php foreach ($requerimientosGerencia as $req): ?>
                        <div class="appointment-modal" id="aprobar-requerimiento-<?= (int) $req['idRequerimiento'] ?>">
                            <a class="appointment-backdrop" href="#gerencia-req-top"></a>
                            <section class="appointment-detail-card confirm-card" role="dialog" aria-modal="true">
                                <a class="modal-close" href="#gerencia-req-top">×</a>
                                <i class="fa-solid fa-circle-check confirm-icon success"></i>
                                <h3>Aprobar requerimiento</h3>
                                <p>¿Estas seguro que deseas aprobar el requerimiento de <?= e($req['personal']) ?>?</p>
                                <form method="post" class="appointment-actions">
                                    <input type="hidden" name="accion" value="evaluar_requerimiento">
                                    <input type="hidden" name="idRequerimiento" value="<?= (int) $req['idRequerimiento'] ?>">
                                    <input type="hidden" name="observacionGerencia" value="<?= e($req['observacion'] ?: 'Requerimiento aprobado por gerencia') ?>">
                                    <a class="outline-action cancel-modal" href="#gerencia-req-top">Cancelar</a>
                                    <button class="save-action" type="submit" name="decision" value="aprobar">Aprobar</button>
                                </form>
                            </section>
                        </div>
                        <div class="appointment-modal" id="rechazar-requerimiento-<?= (int) $req['idRequerimiento'] ?>">
                            <a class="appointment-backdrop" href="#gerencia-req-top"></a>
                            <section class="appointment-detail-card confirm-card" role="dialog" aria-modal="true">
                                <a class="modal-close" href="#gerencia-req-top">×</a>
                                <i class="fa-solid fa-triangle-exclamation confirm-icon danger"></i>
                                <h3>Rechazar requerimiento</h3>
                                <p>¿Estas seguro que deseas rechazar el requerimiento de <?= e($req['personal']) ?>?</p>
                                <form method="post" class="appointment-actions">
                                    <input type="hidden" name="accion" value="evaluar_requerimiento">
                                    <input type="hidden" name="idRequerimiento" value="<?= (int) $req['idRequerimiento'] ?>">
                                    <input type="hidden" name="observacionGerencia" value="<?= e($req['observacion'] ?: 'Requerimiento rechazado por gerencia') ?>">
                                    <a class="outline-action cancel-modal" href="#gerencia-req-top">Cancelar</a>
                                    <button class="save-action danger-save" type="submit" name="decision" value="rechazar">Rechazar</button>
                                </form>
                            </section>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>

            <?php if ($view === 'usuarios'): ?>
                <section class="module-page">
                    <h1>Usuarios y Accesos</h1>
                    <p>Roles definidos: Recepcionista, Odontologo, Asistente Dental, Gerencia General y Paciente.</p>
                    <div class="data-card">
                        <h2>Usuarios registrados</h2>
                        <table><thead><tr><th>Usuario</th><th>Rol</th><th>Correo</th><th>Estado</th><th>Ultimo acceso</th></tr></thead><tbody>
                            <?php foreach ($usuarios as $usuario): ?>
                                <tr><td><?= e($usuario['username']) ?></td><td><?= e($usuario['tipoUsuario']) ?></td><td><?= e($usuario['correo']) ?></td><td><?= (int) $usuario['estado'] === 1 ? 'Activo' : 'Inactivo' ?></td><td><?= e($usuario['ultimoAcceso'] ?? '-') ?></td></tr>
                            <?php endforeach; ?>
                        </tbody></table>
                    </div>
                </section>
            <?php endif; ?>
        </section>
    </main>

    <div class="profile-modal" id="perfil-modal">
        <a class="modal-backdrop" href="#"></a>
        <section class="profile-card" role="dialog" aria-modal="true" aria-labelledby="profile-title">
            <a class="modal-close" href="#">×</a>
            <h2 id="profile-title">Mi perfil</h2>
            <div class="profile-grid">
                <label>Tipo de usuario<input readonly value="<?= e($perfil['tipoUsuario'] ?? '-') ?>"></label>
                <label>Usuario<input readonly value="<?= e($perfil['username'] ?? '-') ?>"></label>
                <label>Email<input readonly value="<?= e($perfil['correoPersonal'] ?: ($perfil['correo'] ?? '-')) ?>"></label>
                <label>Estado<input readonly value="<?= (int) ($perfil['estado'] ?? 0) === 1 ? 'Activo' : 'Inactivo' ?>"></label>
                <label>Nombres<input readonly value="<?= e($perfil['nombres'] ?: '-') ?>"></label>
                <label>Apellidos<input readonly value="<?= e($perfil['apellidos'] ?: '-') ?>"></label>
                <label>Documento<input readonly value="<?= e(trim(($perfil['tipoDocumento'] ?: '') . ' ' . ($perfil['nroDocumento'] ?: '')) ?: '-') ?>"></label>
                <label>Cargo<input readonly value="<?= e($perfil['cargo'] ?: ($perfil['tipoUsuario'] ?? '-')) ?>"></label>
                <label>Telefono<input readonly value="<?= e($perfil['telefono'] ?: '-') ?>"></label>
                <label>Ultimo acceso<input readonly value="<?= e($perfil['ultimoAcceso'] ?: '-') ?>"></label>
            </div>
            <div class="profile-actions">
                <a href="#">Cerrar</a>
            </div>
        </section>
    </div>

    <div class="appointment-modal" id="treatment-confirm-modal" aria-hidden="true">
        <button class="appointment-backdrop treatment-confirm-cancel" type="button" aria-label="Cerrar confirmacion"></button>
        <section class="appointment-detail-card confirm-card" role="dialog" aria-modal="true" aria-labelledby="treatment-confirm-title">
            <button class="modal-close treatment-confirm-cancel" type="button" aria-label="Cerrar">×</button>
            <i class="fa-solid fa-circle-check confirm-icon success" id="treatment-confirm-icon"></i>
            <h3 id="treatment-confirm-title">Finalizar tratamiento</h3>
            <p id="treatment-confirm-message">¿Estas seguro que deseas finalizar este tratamiento?</p>
            <div class="appointment-actions">
                <button class="outline-action treatment-confirm-cancel" type="button">Cancelar</button>
                <button class="save-action" id="treatment-confirm-submit" type="button">Confirmar</button>
            </div>
        </section>
    </div>
    <script>
        let pendingTreatmentForm = null;

        document.addEventListener('click', function (event) {
            const treatmentCancel = event.target.closest('.treatment-confirm-cancel');
            if (treatmentCancel) {
                event.preventDefault();
                const statusInput = pendingTreatmentForm?.querySelector('[name="estadoTratamiento"]');
                if (statusInput) {
                    statusInput.value = 'En Proceso';
                }
                pendingTreatmentForm = null;
                const modal = document.querySelector('#treatment-confirm-modal');
                modal?.classList.remove('is-open');
                modal?.setAttribute('aria-hidden', 'true');
                return;
            }

            const treatmentConfirmSubmit = event.target.closest('#treatment-confirm-submit');
            if (treatmentConfirmSubmit) {
                event.preventDefault();
                const modal = document.querySelector('#treatment-confirm-modal');
                modal?.classList.remove('is-open');
                modal?.setAttribute('aria-hidden', 'true');
                const form = pendingTreatmentForm;
                pendingTreatmentForm = null;
                if (form) {
                    form.requestSubmit ? form.requestSubmit() : form.submit();
                }
                return;
            }

            const treatmentStatusAction = event.target.closest('.treatment-status-action');
            if (treatmentStatusAction) {
                event.preventDefault();
                const form = treatmentStatusAction.closest('.treatment-form');
                if (!form || !form.reportValidity()) {
                    return;
                }

                const statusInput = form.querySelector('[name="estadoTratamiento"]');
                if (statusInput) {
                    statusInput.value = treatmentStatusAction.dataset.status || 'En Proceso';
                }

                pendingTreatmentForm = form;
                const modal = document.querySelector('#treatment-confirm-modal');
                const title = modal?.querySelector('#treatment-confirm-title');
                const message = modal?.querySelector('#treatment-confirm-message');
                const icon = modal?.querySelector('#treatment-confirm-icon');
                const submit = modal?.querySelector('#treatment-confirm-submit');
                const status = treatmentStatusAction.dataset.status || '';

                if (title) title.textContent = treatmentStatusAction.dataset.title || 'Confirmar tratamiento';
                if (message) message.textContent = treatmentStatusAction.dataset.message || '¿Estas seguro que deseas continuar?';
                if (submit) submit.textContent = status === 'Cancelado' ? 'Cancelar tratamiento' : 'Finalizar tratamiento';
                if (icon) {
                    icon.classList.toggle('success', status !== 'Cancelado');
                    icon.classList.toggle('danger', status === 'Cancelado');
                    icon.classList.toggle('fa-circle-check', status !== 'Cancelado');
                    icon.classList.toggle('fa-triangle-exclamation', status === 'Cancelado');
                }
                modal?.classList.add('is-open');
                modal?.setAttribute('aria-hidden', 'false');
                return;
            }

            const treatmentSaveAction = event.target.closest('.treatment-save-action');
            if (treatmentSaveAction) {
                const form = treatmentSaveAction.closest('.treatment-form');
                const statusInput = form?.querySelector('[name="estadoTratamiento"]');
                if (statusInput) {
                    statusInput.value = treatmentSaveAction.dataset.status || 'En Proceso';
                }
                return;
            }

            const doctorHistoryClose = event.target.closest('.doctor-history-modal .modal-close, .doctor-history-modal .appointment-backdrop');
            if (doctorHistoryClose) {
                event.preventDefault();
                closeAllModals();
                history.replaceState(null, '', window.location.pathname + window.location.search);
                return;
            }

            const printButton = event.target.closest('.print-btn');
            if (printButton) {
                event.preventDefault();
                const ticket = printButton.dataset;
                const popup = window.open('', '_blank', 'width=420,height=720');
                if (!popup) {
                    return;
                }

                popup.document.write(`<!doctype html>
                    <html lang="es">
                    <head>
                        <meta charset="utf-8">
                        <title>Ticket ${ticket.ticket}</title>
                        <style>
                            body { font-family: Arial, sans-serif; margin: 0; color: #111; }
                            .ticket { box-sizing: border-box; padding: 20px 18px; width: 300px; }
                            h1 { font-size: 24px; margin: 0; text-align: center; }
                            .center { text-align: center; }
                            .muted { color: #555; }
                            hr { border: 0; border-top: 1px solid #111; margin: 18px 0; }
                            p { font-size: 14px; margin: 10px 0; }
                            table { border-collapse: collapse; font-size: 14px; width: 100%; }
                            th { border-bottom: 1px solid #111; text-align: left; }
                            td { padding: 4px 0; }
                            td:last-child, th:last-child { text-align: right; }
                            .total { border-top: 1px solid #111; font-weight: 700; }
                            .thanks { margin-top: 36px; text-align: center; }
                            @media print { body { margin: 0; } .ticket { width: 80mm; } }
                        </style>
                    </head>
                    <body>
                        <section class="ticket">
                            <h1>MiliDent</h1>
                            <p class="center muted">- Lima<br>Tel: 921268372<br>Ticket numero: ${ticket.ticket}</p>
                            <hr>
                            <p>Fecha: ${ticket.fecha} Hora: ${ticket.hora}</p>
                            <p>Moneda: Soles</p>
                            <p>Cliente: ${ticket.paciente}</p>
                            <table>
                                <thead><tr><th>Cant</th><th>Item</th><th>Precio</th></tr></thead>
                                <tbody><tr><td>1</td><td>${ticket.concepto}</td><td>S/ ${ticket.monto}</td></tr></tbody>
                                <tfoot><tr class="total"><td colspan="2">Total pagado:</td><td>S/ ${ticket.monto}</td></tr></tfoot>
                            </table>
                            <p>Tipo de pago: ${ticket.medio}</p>
                            <p>Cajero: ${ticket.cajero}</p>
                            <p class="thanks">Gracias</p>
                        </section>
                        <script>window.addEventListener('load', function () { window.print(); });<\/script>
                    </body>
                    </html>`);
                popup.document.close();
                return;
            }

            const modalLink = event.target.closest('a[href^="#cita-"], a[href^="#cuenta-"], a[href^="#confirmar-solicitud-"], a[href^="#rechazar-solicitud-"], a[href^="#agendar-"], a[href^="#consulta-"], a[href^="#reprogramar-"], a[href^="#seguimiento-"], a[href^="#asistencia-"], a[href^="#eliminar-"], a[href^="#pago-pendiente-"], a[href^="#cuotas-plan-"], a[href^="#cuotas-cuenta-"], a[href^="#editar-insumo-"], a[href^="#desactivar-insumo-"], a[href^="#activar-insumo-"], a[href^="#eliminar-insumo-"], a[href^="#editar-requerimiento-"], a[href^="#desactivar-requerimiento-"], a[href^="#eliminar-requerimiento-"], a[href^="#aprobar-requerimiento-"], a[href^="#rechazar-requerimiento-"], a[href^="#historia-"], a[href^="#citas-mes-"], a[href="#nuevo-paciente"], a[href="#nuevo-ingreso"], a[href="#nuevo-seguimiento-pago"], a[href="#nuevo-insumo"], a[href="#nueva-categoria-insumo"], a[href="#nuevo-requerimiento"]');
            if (modalLink) {
                event.preventDefault();
                document.querySelectorAll('.appointment-modal.is-open').forEach(function (modal) {
                    modal.classList.remove('is-open');
                });
                document.querySelectorAll('.appointment-popover.is-open').forEach(function (modal) {
                    modal.classList.remove('is-open');
                });

                const modal = document.querySelector(modalLink.getAttribute('href'));
                if (modal) {
                    if (modal.classList.contains('appointment-popover')) {
                        const rect = modalLink.getBoundingClientRect();
                        const cardWidth = 330;
                        const gap = 12;
                        let left = rect.right + gap;
                        let top = rect.top - 8;

                        if (left + cardWidth > window.innerWidth - 14) {
                            left = rect.left - cardWidth - gap;
                        }

                        if (left < 14) {
                            left = Math.max(14, (window.innerWidth - cardWidth) / 2);
                        }

                        top = Math.max(14, Math.min(top, window.innerHeight - 360));
                        modal.style.setProperty('--popover-left', `${left}px`);
                        modal.style.setProperty('--popover-top', `${top}px`);
                    }
                    modal.classList.add('is-open');
                    modal.querySelectorAll('.schedule-form').forEach(updateScheduleServiceFields);
                    modal.querySelectorAll('.payment-schedule-form').forEach(updatePaymentScheduleForm);
                }
                return;
            }

            const closeLink = event.target.closest('.modal-close, .modal-backdrop, .appointment-backdrop, .popover-backdrop, .profile-actions a');
            if (closeLink) {
                event.preventDefault();
                closeAllModals();
            }

            const cancelModal = event.target.closest('.cancel-modal');
            if (cancelModal) {
                event.preventDefault();
                closeAllModals();
            }

            const rowActionSummary = event.target.closest('.row-actions summary');
            if (rowActionSummary) {
                const details = rowActionSummary.closest('.row-actions');
                document.querySelectorAll('.row-actions[open]').forEach(function (openDetails) {
                    if (openDetails !== details) {
                        openDetails.removeAttribute('open');
                    }
                });
                const menu = details.querySelector('div');
                const rect = rowActionSummary.getBoundingClientRect();
                const menuWidth = 210;
                const left = Math.max(12, Math.min(rect.right - menuWidth, window.innerWidth - menuWidth - 12));
                const top = Math.min(rect.bottom + 8, window.innerHeight - 150);
                menu.style.setProperty('--actions-left', `${left}px`);
                menu.style.setProperty('--actions-top', `${top}px`);
            }

            const historyTab = event.target.closest('[data-history-tab]');
            if (historyTab) {
                event.preventDefault();
                const card = historyTab.closest('.history-card');
                const tab = historyTab.dataset.historyTab;
                if (!card || !tab) {
                    return;
                }

                card.querySelectorAll('[data-history-tab]').forEach(function (item) {
                    item.classList.toggle('active', item.dataset.historyTab === tab);
                });
                card.querySelectorAll('[data-history-screen]').forEach(function (screen) {
                    screen.classList.toggle('active', screen.dataset.historyScreen === tab);
                });
            }
        });

        document.addEventListener('submit', function (event) {
            const accountForm = event.target.closest('.account-form');
            if (!accountForm || accountForm.dataset.whatsappSent === '1') {
                return;
            }

            const advance = Number(accountForm.querySelector('[name="adelanto"]')?.value || 0);
            const total = Number(accountForm.querySelector('[name="montoTotal"]')?.value || 0);
            const concept = accountForm.querySelector('[name="concepto"]')?.value || 'Adelanto de cita';
            if (advance <= 0) {
                event.preventDefault();
                alert('Ingrese el monto del adelanto de cita antes de enviar el WhatsApp.');
                return;
            }

            const patient = accountForm.dataset.paciente || 'paciente';
            const service = accountForm.dataset.servicio || 'servicio odontologico';
            const date = accountForm.dataset.fecha || '';
            const time = accountForm.dataset.hora || '';
            const phone = normalizeWhatsappPhone(accountForm.dataset.telefono || '');
            const message = [
                `Hola ${patient},`,
                '',
                `Te escribimos de Milident para informarte que tu solicitud de cita ha sido evaluada.`,
                `Para confirmar tu cita de ${service} programada para el ${date} a las ${time}, se requiere un adelanto de cita.`,
                '',
                `Concepto: ${concept}`,
                `Monto total del servicio: S/ ${total.toFixed(2)}`,
                `Adelanto solicitado: S/ ${advance.toFixed(2)}`,
                '',
                'Metodos de pago disponibles 😃',
                '',
                'Recuerda que nos debes enviar una foto o captura del pago realizado para proceder con la confirmacion de tu cita 😸',
                '',
                '📌 DATOS BANCARIOS:',
                '📲 YAPE',
                '• Numero de Celular: 997 837 320',
                '• Titular: Carmen Luisa Dipas M.',
                '',
                '💰 BCP:',
                '• Ahorros Soles:',
                '19106401977042',
                '• Titular: Carmen Luisa Dipas M.',
                '',
                'Cuando realices el pago, por favor envia la foto o captura por este mismo chat.'
            ].join('\n');

            accountForm.dataset.whatsappSent = '1';
            window.open(`https://wa.me/${phone}?text=${encodeURIComponent(message)}`, '_blank', 'noopener');
        });

        function normalizeWhatsappPhone(value) {
            let phone = String(value || '').replace(/\D/g, '');
            if (phone.length === 9) {
                phone = `51${phone}`;
            }
            return phone;
        }

        document.addEventListener('change', function (event) {
            if (event.target.matches('.lesion-picker input[type="radio"]')) {
                const toothCard = event.target.closest('.tooth-card');
                const toothCheck = toothCard?.querySelector('.tooth-check');
                const toothActive = toothCard?.querySelector('.tooth-active');
                if (toothCheck) {
                    toothCheck.checked = true;
                }
                if (toothActive) {
                    toothActive.checked = false;
                }
                return;
            }

            if (event.target.matches('.payment-account-select')) {
                updatePaymentScheduleForm(event.target.closest('.payment-schedule-form'));
                return;
            }

            if (event.target.matches('.income-service, .income-type, .income-advance')) {
                const form = event.target.closest('.income-form');
                updateIncomePicker(form);
                return;
            }

            if (event.target.matches('.income-qty, .income-price')) {
                updateIncomeTotal(event.target.closest('.income-form'));
                return;
            }

            if (!event.target.matches('.motivo-select, .hora-inicio')) {
                return;
            }

            const form = event.target.closest('.schedule-form');
            if (!form) {
                return;
            }

            updateScheduleServiceFields(form, event.target.matches('.motivo-select'));
        });

        document.addEventListener('input', function (event) {
            if (event.target.matches('.payment-balance, .payment-installment-count')) {
                updatePaymentInstallment(event.target.closest('.payment-schedule-form'));
                return;
            }

            if (event.target.matches('.income-qty, .income-price, .income-advance')) {
                if (event.target.matches('.income-advance')) {
                    updateIncomePicker(event.target.closest('.income-form'));
                    return;
                }
                updateIncomeTotal(event.target.closest('.income-form'));
            }
        });

        function updateScheduleServiceFields(form, syncPrice = false) {
            if (!form) return;
            const motivo = form.querySelector('.motivo-select');
            const inicio = form.querySelector('.hora-inicio');
            const fin = form.querySelector('.hora-fin');
            const price = form.querySelector('.schedule-price');
            const selected = motivo?.options[motivo.selectedIndex];
            if (syncPrice && price && selected) {
                price.value = Number(selected.dataset.price || 0).toFixed(2);
            }
            const duration = Number(selected?.dataset.duration || 60);

            if (!inicio.value || !fin) {
                return;
            }

            const match = inicio.value.trim().match(/^(\d{1,2}):(\d{2})\s*(AM|PM)?$/i);
            if (!match) {
                return;
            }

            let hours = Number(match[1]);
            const minutes = Number(match[2]);
            const period = (match[3] || '').toUpperCase();
            if (period === 'PM' && hours < 12) hours += 12;
            if (period === 'AM' && hours === 12) hours = 0;

            const date = new Date(2000, 0, 1, hours, minutes + duration, 0);
            const outputHours = date.getHours();
            const outputPeriod = outputHours >= 12 ? 'PM' : 'AM';
            const displayHours = outputHours % 12 || 12;
            fin.value = `${String(displayHours).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')} ${outputPeriod}`;
        }

        function updatePaymentScheduleForm(form) {
            if (!form) return;
            const select = form.querySelector('.payment-account-select');
            const selected = select?.options[select.selectedIndex];
            const details = form.querySelector('.payment-selected-details');
            const hasSelection = Boolean(selected?.value);
            details?.classList.toggle('is-visible', hasSelection);
            details?.setAttribute('aria-hidden', hasSelection ? 'false' : 'true');
            form.querySelector('.payment-patient').value = selected?.dataset.patient || '';
            form.querySelector('.payment-concept').value = selected?.dataset.concept || '';
            form.querySelector('.payment-balance').value = Number(selected?.dataset.balance || 0).toFixed(2);
            updatePaymentInstallment(form);
        }

        function closeAllModals() {
            document.querySelectorAll('.appointment-modal.is-open').forEach(function (modal) {
                modal.classList.remove('is-open');
            });
            document.querySelectorAll('.appointment-popover.is-open').forEach(function (modal) {
                modal.classList.remove('is-open');
            });
            document.querySelectorAll('.profile-modal:target, .appointment-modal:target').forEach(function () {
                if (window.location.hash) {
                    history.replaceState(null, '', window.location.pathname + window.location.search);
                }
            });
        }

        function updatePaymentInstallment(form) {
            if (!form) return;
            const balance = Number(form.querySelector('.payment-balance')?.value || 0);
            const count = Math.max(1, Number(form.querySelector('.payment-installment-count')?.value || 1));
            form.querySelector('.payment-installment').value = (balance / count).toFixed(2);
        }

        function updateIncomePicker(form) {
            if (!form) return;
            const service = form.querySelector('.income-service');
            const type = form.querySelector('.income-type');
            const serviceField = form.querySelector('.income-service-field');
            const advanceField = form.querySelector('.income-advance-field');
            const advance = form.querySelector('.income-advance');
            const option = service.options[service.selectedIndex];

            const usesService = type.value === 'Servicios';
            serviceField.classList.toggle('is-hidden', !usesService);
            advanceField.classList.toggle('is-hidden', usesService);

            const name = usesService && option.value ? option.text.replace(/ · S\/.*$/, '') : type.value;
            const price = usesService ? Number(option.dataset.price || 0) : Number(advance.value || 0);
            service.disabled = !usesService;

            form.querySelector('.item-name').textContent = name || '-';
            form.querySelector('.income-concept').value = name || '';
            form.querySelector('.income-price').value = price.toFixed(2);
            updateIncomeTotal(form);
        }

        function updateIncomeTotal(form) {
            if (!form) return;
            const qty = Number(form.querySelector('.income-qty')?.value || 1);
            const price = Number(form.querySelector('.income-price')?.value || 0);
            const subtotal = Math.max(0, qty * price);
            form.querySelector('.income-subtotal').textContent = `S/ ${subtotal.toFixed(2)}`;
            form.querySelector('.income-total strong').textContent = `S/ ${subtotal.toFixed(2)}`;
        }
    </script>
</body>
</html>
