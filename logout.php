<?php
session_start();
session_destroy();
header('Location: quienes_somos.php');
exit;
