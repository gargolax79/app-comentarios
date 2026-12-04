<?php
// ARCHIVO DE LABORATORIO (Semana 11) — falla controlada para demostrar el SAST.
// La versión vulnerable imprimía la entrada sin escapar. Esta es la corrección:
// la salida se escapa antes de mostrarse (REQ-S02).
// NO MERGEAR: es una demostración, no una feature de la app.

declare(strict_types=1);

$texto = $_GET['texto'] ?? '';
echo htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
