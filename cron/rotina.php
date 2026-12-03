<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config.php';
[$exp, $av] = Vaga::rotina();
$limpas = Auth::pruneAttempts();
echo date('c') . " avisos enviados: expiradas=$exp vencendo=$av | tentativas de login antigas apagadas=$limpas\n";
