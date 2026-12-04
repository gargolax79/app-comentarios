<?php
// ARCHIVO DE LABORATORIO (Semana 11) — falla controlada para demostrar el SAST.
// NO MERGEAR: imprime entrada del usuario sin escapar a propósito (XSS).
// La corrección se hace en el mismo PR para ver el gate pasar de rojo a verde.

declare(strict_types=1);

$texto = $_GET['texto'] ?? '';
echo $texto;
