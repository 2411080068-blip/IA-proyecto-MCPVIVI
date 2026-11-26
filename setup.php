<?php
require __DIR__.'/app.php';
if (PHP_SAPI !== 'cli') exit(1);
if (!is_dir(__DIR__.'/var/sessions')) mkdir(__DIR__.'/var/sessions', 0700, true);
$mysql = db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
$id = $mysql ? 'INTEGER PRIMARY KEY AUTO_INCREMENT' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
$schema = [
    "usuarios (id $id,nombre VARCHAR(80),cuenta VARCHAR(32) UNIQUE NOT NULL,clave VARCHAR(255),rol VARCHAR(24))",
    "turnos (id $id,usuario_id INTEGER NOT NULL,fase VARCHAR(12),inicio VARCHAR(19),cerrado VARCHAR(19), FOREIGN KEY(usuario_id) REFERENCES usuarios(id))",
    "productos (codigo VARCHAR(16) PRIMARY KEY,nombre VARCHAR(100),stock INTEGER,precio DECIMAL(9,2))",
    "ordenes (codigo VARCHAR(16) PRIMARY KEY,proveedor VARCHAR(100),emision VARCHAR(10),entrega VARCHAR(10))",
    "lineas (orden_id VARCHAR(16),producto_id VARCHAR(16),cantidad INTEGER,PRIMARY KEY(orden_id,producto_id),FOREIGN KEY(orden_id) REFERENCES ordenes(codigo),FOREIGN KEY(producto_id) REFERENCES productos(codigo))",
    "tareas (codigo VARCHAR(16) PRIMARY KEY,fase VARCHAR(12),nombre VARCHAR(120))",
    "marcas (turno_id INTEGER,codigo VARCHAR(16),fecha VARCHAR(19),PRIMARY KEY(turno_id,codigo),FOREIGN KEY(turno_id) REFERENCES turnos(id),FOREIGN KEY(codigo) REFERENCES tareas(codigo))",
    "incidencias (id $id,turno_id INTEGER NOT NULL,categoria VARCHAR(24),detalle TEXT,fecha VARCHAR(19),FOREIGN KEY(turno_id) REFERENCES turnos(id))",
    "mermas (id $id,turno_id INTEGER NOT NULL,codigo VARCHAR(16),cantidad INTEGER,detalle TEXT,fecha VARCHAR(19),FOREIGN KEY(turno_id) REFERENCES turnos(id), FOREIGN KEY(codigo) REFERENCES productos(codigo))",
    "reportes (turno_id INTEGER PRIMARY KEY,contenido TEXT,FOREIGN KEY(turno_id) REFERENCES turnos(id))",
    "sensores (codigo VARCHAR(16) PRIMARY KEY,ubicacion VARCHAR(80),celsius DECIMAL(5,2),maximo DECIMAL(5,2),fecha VARCHAR(19))",
];
foreach ($schema as $table) db()->exec("CREATE TABLE IF NOT EXISTS $table");
if (sql('SELECT COUNT(*) FROM usuarios')->fetchColumn()) { echo "La base ya tiene datos.\n"; exit; }
db()->beginTransaction();
try {
    foreach (['jefe'=>'Jefatura Demo','supervisor'=>'Supervisión Demo','reponedor'=>'Reposición Demo','recepcion'=>'Recepción Demo'] as $role=>$name) {
        sql('INSERT INTO usuarios(nombre,cuenta,clave,rol) VALUES(?,?,?,?)', [$name,$role,password_hash('Tuti-demo-26', PASSWORD_DEFAULT),$role]);
    }
    $products = ['Arroz integral 1 kg','Leche entera 1 L','Yogur natural 1 L','Aceite vegetal 1 L','Pan de molde','Manzana roja 1 kg','Agua sin gas 2 L','Café molido 250 g','Galletas de avena','Huevos x 12','Pasta corta 500 g','Atún en agua','Harina sin preparar','Azúcar rubia 1 kg','Queso fresco 250 g','Mantequilla 200 g','Tomate 1 kg','Avena 500 g','Lenteja 500 g','Chocolate 100 g'];
    foreach ($products as $i=>$name) {
        $code = sprintf('P%03d',$i+1);
        $order = sprintf('OC-%03d',$i+1);
        sql('INSERT INTO productos VALUES(?,?,?,?)',[$code,$name,$i === 0 ? 42 : ($i*11)%53,$i === 0 ? 8.90 : 4.5+$i*0.65]);
        sql('INSERT INTO ordenes VALUES(?,?,?,?)',[$order,['Andes Demo','Costa Demo','Valle Demo'][$i%3],'2026-11-24','2026-11-26']);
        sql('INSERT INTO lineas VALUES(?,?,?)',[$order,$code,24+$i]);
    }
    foreach (['A01'=>'Verificar limpieza de pasillos','A02'=>'Revisar cámaras y vitrinas','A03'=>'Verificar etiquetas y precios','C01'=>'Consolidar mermas e incidencias','C02'=>'Comprobar limpieza de zonas operativas','C03'=>'Verificar accesos y equipos'] as $code=>$name) {
        sql('INSERT INTO tareas VALUES(?,?,?)',[$code,$code[0]==='A'?'apertura':'cierre',$name]);
    }
    for ($i=1;$i<=15;$i++) {
        sql('INSERT INTO sensores VALUES(?,?,?,?,?)',[sprintf('S%02d',$i),"Vitrina demo $i",$i===1?7.2:3.5,5.0,'2026-11-26 08:15:00']);
    }
    db()->commit();
    echo "Base de datos preparada.\n";
} catch (Throwable $error) { db()->rollBack(); throw $error; }
