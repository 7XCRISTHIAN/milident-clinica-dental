<?php
require __DIR__ . '/config.php';

if (!isset($_SESSION['usuario'])) {
    redirect('/clinica_dental/login.php');
}

redirect($_SESSION['usuario']['rol'] === 'Paciente' ? '/clinica_dental/paciente.php' : '/clinica_dental/admin/');
