<?php
// Doble HTTP de n8n para probar el contrato y la confirmación en PHP.
if (PHP_SAPI !== 'cli-server') exit(1);
$body = json_decode(file_get_contents('php://input'),true);
if (($_SERVER['HTTP_X_TUTI_KEY'] ?? '') !== 'prueba-local' || ($body['rol'] ?? '') !== 'supervisor' || empty($body['turno'])) {
    http_response_code(403);
    exit;
}
header('Content-Type: application/json');
echo json_encode(['respuesta'=>json_encode([
    'accion'=>'proponer_incidencia',
    'categoria'=>'equipamiento',
    'detalle'=>'Alerta de temperatura de la vitrina S01.',
])]);
