<?php
require __DIR__ . '/../config.php';

session_destroy();
redirect('/clinica_dental/login.php');
