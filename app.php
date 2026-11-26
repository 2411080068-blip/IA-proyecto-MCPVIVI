<?php
declare(strict_types=1);
date_default_timezone_set('America/Lima');
if (is_file(__DIR__.'/config.local.php')) require __DIR__.'/config.local.php';
function cfg(string $name, string $default = ''): string {
    return getenv($name) === false ? $default : (string)getenv($name);
}
function db(): PDO {
    static $db;
    if ($db) return $db;
    $dsn = cfg('DB_DSN', 'sqlite:'.__DIR__.'/var/vivanda.sqlite');
    $db = new PDO($dsn, cfg('DB_USER'), cfg('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $db->exec('PRAGMA foreign_keys=ON');
        $db->exec('PRAGMA busy_timeout=3000');
    }
    return $db;
}
function sql(string $query, array $args = []): PDOStatement {
    $q = db()->prepare($query);
    $q->execute($args);
    return $q;
}
function now(): string { return date('Y-m-d H:i:s'); }
function fail(string $message, int $code = 400): never { throw new DomainException($message, $code); }
function limitText(array $input, string $key, int $min, int $max): string {
    $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    if (mb_strlen($value) < $min || mb_strlen($value) > $max) fail("El campo $key admite entre $min y $max caracteres.");
    return $value;
}
function role(array $user, string ...$roles): void {
    if (!in_array($user['rol'], $roles, true)) fail('Tu perfil no tiene permiso para esta operación.', 403);
}
function shift(int $user): ?array {
    return sql('SELECT * FROM turnos WHERE usuario_id=? AND cerrado IS NULL ORDER BY id DESC LIMIT 1', [$user])->fetch() ?: null;
}
function checklist(array $turn): array {
    return sql('SELECT t.codigo,t.nombre,m.fecha FROM tareas t LEFT JOIN marcas m ON m.codigo=t.codigo AND m.turno_id=? WHERE t.fase=? ORDER BY t.codigo', [$turn['id'], $turn['fase']])->fetchAll();
}
function report(array $turn, string $nombre): string {
    $id = $turn['id'];
    $mermas = sql('SELECT codigo,cantidad,detalle FROM mermas WHERE turno_id=? ORDER BY id', [$id])->fetchAll();
    $eventos = sql('SELECT categoria,detalle FROM incidencias WHERE turno_id=? ORDER BY id', [$id])->fetchAll();
    $items = checklist($turn);
    $done = count(array_filter($items, fn($item) => $item['fecha']));
    $result = "# Turno $id\n- Responsable: $nombre\n- Inicio: {$turn['inicio']}\n- Cierre: {$turn['cerrado']}\n- Checklist: $done/".count($items)."\n";
    foreach ($items as $item) {
        $status = $item['fecha'] ? 'validada '.$item['fecha'] : 'pendiente';
        $result .= "  - {$item['codigo']} · {$item['nombre']} · $status\n";
    }
    $result .= '- Unidades de merma: '.array_sum(array_column($mermas,'cantidad'))."\n";
    foreach ($mermas as $item) $result .= "  - {$item['codigo']} × {$item['cantidad']} · {$item['detalle']}\n";
    $result .= '- Incidencias: '.count($eventos)."\n";
    foreach ($eventos as $item) $result .= "  - {$item['categoria']} · {$item['detalle']}\n";
    if (!$mermas && !$eventos && !$done) $result .= "- Sin eventos registrados.\n";
    return $result;
}
function closeShift(array $turn, array $user): void {
    $turn['cerrado'] = now();
    $text = report($turn, $user['nombre']);
    sql('UPDATE turnos SET cerrado=? WHERE id=?', [$turn['cerrado'], $turn['id']]);
    sql('INSERT INTO reportes(turno_id,contenido) VALUES(?,?)', [$turn['id'], $text]);
}
function data(array $user): array {
    $turn = shift((int)$user['id']);
    $id = $turn['id'] ?? 0;
    $readReports = $user['rol'] === 'jefe';
    return [
        'usuario' => $user, 'turno' => $turn, 'tareas' => $turn ? checklist($turn) : [],
        'incidencias' => sql('SELECT id,categoria,detalle,fecha FROM incidencias WHERE turno_id=? ORDER BY id DESC', [$id])->fetchAll(),
        'mermas' => sql('SELECT id,codigo,cantidad,detalle,fecha FROM mermas WHERE turno_id=? ORDER BY id DESC', [$id])->fetchAll(),
        'reportes' => $readReports ? sql('SELECT turno_id,contenido FROM reportes ORDER BY turno_id DESC')->fetchAll() : [],
        'productos' => sql('SELECT codigo,nombre FROM productos ORDER BY nombre')->fetchAll(),
        'catalogo' => $readReports ? sql('SELECT codigo,nombre,stock,precio FROM productos ORDER BY nombre,codigo')->fetchAll() : [],
        'sensores' => sql('SELECT codigo,ubicacion,celsius,maximo,fecha FROM sensores ORDER BY codigo')->fetchAll(),
    ];
}
