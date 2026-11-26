<?php
declare(strict_types=1);
require dirname(__DIR__).'/app.php';
ini_set('display_errors', '0');
ini_set('session.use_strict_mode', '1');
session_save_path(dirname(__DIR__).'/var/sessions');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function send(array $result, int $status = 200): never {
    http_response_code($status);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}
function agent(array $user, ?array $turn, string $message): array {
    $url = cfg('N8N_WEBHOOK');
    $secret = cfg('N8N_SECRET');
    if (!$url || !$secret) fail('Configura el webhook y la credencial de n8n para usar el asistente.', 503);
    $payload = json_encode([
        'mensaje'=>$message, 'sesion'=>hash('sha256',session_id().':'.($turn['id'] ?? 'sin-turno')),
        'rol'=>$user['rol'], 'turno'=>$turn['id'] ?? null,
    ], JSON_THROW_ON_ERROR);
    $ch = curl_init($url);
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Tuti-Key: '.$secret],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_TIMEOUT=>9]);
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $reply = is_string($raw) ? json_decode($raw,true) : null;
    if ($status !== 200 || !is_string($reply['respuesta'] ?? null) || trim($reply['respuesta']) === '') fail('El asistente no respondió a tiempo o el servicio no está disponible. Puedes reintentar.', 503);
    $text = $reply['respuesta'];
    $proposal = json_decode(trim(preg_replace('/^ *\x60{3}(?:json)?\s*|\s*\x60{3} *$/u','',trim($text))),true);
    if (($proposal['accion'] ?? null) !== 'proponer_incidencia' || $user['rol'] !== 'supervisor' || !$turn) {
        return ['respuesta'=>preg_replace('/\b((?:soy|me llamo)\s+)(?:el\s+)?(?:Asistente\s+Vivanda|(?:asistente\s+)?Tuti)\b/iu', '$1el Asistente ViviBot', $text)];
    }
    $category = category($proposal['categoria'] ?? '');
    $detail = limitText($proposal,'detalle',10,1000);
    $token = bin2hex(random_bytes(16));
    $_SESSION['proposal'] = ['token'=>$token,'turno'=>$turn['id'],'categoria'=>$category,'detalle'=>$detail];
    return ['respuesta'=>"¿Confirmas el registro de esta incidencia?\n$category · $detail",'confirmacion'=>$token];
}
function category(mixed $value): string {
    if (!in_array($value,['infraestructura','equipamiento','abastecimiento','seguridad','clima'],true)) fail('Selecciona una categoría válida.');
    return $value;
}
function recordIncident(array $user, ?array $turn, array $input): int {
    role($user,'supervisor');
    if (!$turn) fail('Inicia un turno antes de registrar una incidencia.',409);
    sql('INSERT INTO incidencias(turno_id,categoria,detalle,fecha) VALUES(?,?,?,?)',[$turn['id'],category($input['categoria'] ?? ''),limitText($input,'detalle',10,1000),now()]);
    return (int)db()->lastInsertId();
}
try {
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    $user = $_SESSION['user'] ?? null;
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        send(['csrf'=>$_SESSION['csrf'],'data'=>$user ? data($user) : null,'chat'=>$_SESSION['chat'] ?? [],
            'confirmacion'=>$_SESSION['proposal']['token'] ?? null]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Método no admitido.',405);
    if (!hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) fail('La sesión expiró. Recarga la página.',403);
    $input = json_decode(file_get_contents('php://input'),true);
    if (!is_array($input)) fail('Solicitud inválida.');
    $action = $input['action'] ?? '';
    if ($action === 'login') {
        $row = sql('SELECT id,nombre,cuenta,clave,rol FROM usuarios WHERE cuenta=?',[limitText($input,'cuenta',1,32)])->fetch();
        if (!$row || !password_verify(limitText($input,'clave',1,100),$row['clave'])) fail('Credenciales incorrectas.',401);
        unset($row['clave']);
        session_regenerate_id(true);
        $_SESSION = ['csrf'=>bin2hex(random_bytes(32)), 'user'=>$row];
        send(['csrf'=>$_SESSION['csrf'],'data'=>data($row)]);
    }
    if (!$user) fail('Inicia sesión para continuar.',401);
    if ($action === 'logout') { $_SESSION=[]; session_destroy(); send([]); }
    $writes = in_array($action,['iniciar','cerrar','marcar','merma','incidencia','confirmar','producto'],true);
    if ($writes) {
        db()->beginTransaction();
        if (db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            sql('SELECT id FROM usuarios WHERE id=? FOR UPDATE', [$user['id']])->fetchColumn();
        } else {
            sql('UPDATE usuarios SET id=id WHERE id=?', [$user['id']]);
        }
    }
    $turn = shift((int)$user['id']);
    $result = [];
    switch ($action) {
        case 'producto':
            role($user,'jefe');
            $code = strtoupper(limitText($input,'codigo',1,16));
            $name = limitText($input,'nombre',2,100);
            $stock = limitText($input,'stock',1,9);
            $price = str_replace(',', '.', limitText($input,'precio',1,10));
            if (!preg_match('/^[A-Z0-9-]+$/D',$code)) fail('Usa letras, números o guiones en el código.');
            if (!preg_match('/^[0-9]+$/D',$stock)) fail('El stock debe ser un entero igual o mayor que cero.');
            if (!preg_match('/^[0-9]{1,7}(?:\.[0-9]{1,2})?$/D',$price)) fail('Ingresa un precio válido con hasta dos decimales.');
            if (sql('SELECT codigo FROM productos WHERE codigo=?',[$code])->fetchColumn()) fail('El código ya existe.',409);
            sql('INSERT INTO productos(codigo,nombre,stock,precio) VALUES(?,?,?,?)',[$code,$name,(int)$stock,$price]);
            $result['codigo'] = $code;
            break;
        case 'iniciar':
            if ($turn) fail('Ya tienes un turno activo.',409);
            $phase = $input['fase'] ?? '';
            if (!in_array($phase,['apertura','cierre'],true)) fail('Selecciona apertura o cierre.');
            sql('INSERT INTO turnos(usuario_id,fase,inicio) VALUES(?,?,?)',[$user['id'],$phase,now()]);
            unset($_SESSION['chat'],$_SESSION['proposal']);
            break;
        case 'cerrar':
            if (!$turn) fail('No tienes un turno activo.',409);
            closeShift($turn,$user);
            unset($_SESSION['chat'],$_SESSION['proposal']);
            break;
        case 'marcar':
            role($user,'supervisor');
            if (!$turn) fail('Inicia un turno.',409);
            $code = limitText($input,'codigo',1,16);
            $task = array_column(checklist($turn),null,'codigo')[$code] ?? null;
            if (!$task) fail('El ítem no pertenece a este turno.',404);
            if ($task['fecha']) fail('El ítem ya fue validado.',409);
            sql('INSERT INTO marcas VALUES(?,?,?)',[$turn['id'],$code,now()]);
            break;
        case 'merma':
            role($user,'reponedor');
            if (!$turn) fail('Inicia un turno.',409);
            $code = limitText($input,'codigo',1,16);
            if (!sql('SELECT codigo FROM productos WHERE codigo=?',[$code])->fetchColumn()) fail('Código de producto no encontrado.',404);
            $quantity = filter_var($input['cantidad'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
            if ($quantity===false || is_bool($input['cantidad']) || is_float($input['cantidad'])) fail('La cantidad debe ser un entero positivo.');
            sql('INSERT INTO mermas(turno_id,codigo,cantidad,detalle,fecha) VALUES(?,?,?,?,?)',[$turn['id'],$code,$quantity,limitText($input,'detalle',10,500),now()]);
            break;
        case 'incidencia':
            $result['id'] = recordIncident($user,$turn,$input);
            break;
        case 'confirmar':
            $proposal = $_SESSION['proposal'] ?? null;
            if (!$proposal || !$turn || $turn['id'] !== $proposal['turno'] || !hash_equals($proposal['token'], (string)($input['token'] ?? ''))) fail('La propuesta ya no está disponible.',409);
            $result['id'] = recordIncident($user,$turn,$proposal);
            unset($_SESSION['proposal']);
            $_SESSION['chat'][] = ['quien'=>'Asistente ViviBot','texto'=>"Incidencia #{$result['id']} registrada."];
            break;
        case 'chat':
            unset($_SESSION['proposal']);
            $message = limitText($input,'mensaje',1,1000);
            $catalog = preg_match('/^[\s¿¡]*(?:por favor[, ]+)?(?:(?:list\w*|mu[eé]str\w*|dame|quiero ver|ver|consulta\w*)\s+(?:(?:el|la)\s+)?(?:cat[aá]logo(?:\s+(?:completo|de productos))?|(?:lista completa de |todos los |los )?productos(?:\s+existentes)?)|cu[aá]les son los productos|cat[aá]logo(?:\s+completo)?)(?:\s+(?:de la tienda|disponibles|existentes|de vivanda))*[\s?!.,]*$/iu',$message);
            if ($catalog) {
                $products = sql('SELECT codigo,nombre,stock,precio FROM productos ORDER BY nombre,codigo')->fetchAll();
                $lines = array_map(fn($p) => "{$p['codigo']} · {$p['nombre']} · {$p['stock']} un. · S/ ".number_format((float)$p['precio'],2,'.',''),$products);
                $result = ['respuesta'=>'Catálogo de la tienda · '.count($lines)." productos\n".implode("\n",$lines)];
            } else {
                $result = agent($user,$turn,$message);
            }
            $_SESSION['chat'][] = ['quien'=>'Tú','texto'=>$message];
            $_SESSION['chat'][] = ['quien'=>'Asistente ViviBot','texto'=>$result['respuesta'],'confirmacion'=>$result['confirmacion'] ?? null];
            break;
        default: fail('Operación desconocida.',404);
    }
    if ($writes) db()->commit();
    send($result + ['data'=>data($user),'chat'=>$_SESSION['chat'] ?? [],'confirmacion'=>$_SESSION['proposal']['token'] ?? null]);
} catch(DomainException $error) {
    if (!empty($writes) && db()->inTransaction()) db()->rollBack();
    send(['error'=>$error->getMessage()],$error->getCode());
} catch(Throwable $error) {
    if (!empty($writes) && db()->inTransaction()) db()->rollBack();
    error_log($error->getMessage());
    send(['error'=>'No se pudo completar la operación.'],500);
}
