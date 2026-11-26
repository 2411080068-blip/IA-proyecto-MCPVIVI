# APK-TUTI 2.0

**Asistente Inteligente de Operaciones de Tienda Vivanda**  
Universidad Nacional de Cañete · Inteligencia Artificial y Sistemas Expertos · 2026-II

- CHAUPIN SOTA JUAN PEDRO
- FLORES SAUÑE HUGO ANGEL
- HUAMAN HUARACA MARIA MELINA
- SANCHEZ MEDRANO ALONDRA DE JESUS

La aplicación registra actividades de apertura y cierre, incidencias y mermas por turno. El Asistente ViviBot responde con herramientas sobre la base de la aplicación, recupera extractos de manuales y puede proponer el registro de una incidencia. El supervisor revisa y confirma la propuesta antes de guardarla.

## Material de entrega

- [Propuestas y alcance](docs/propuestas.md)
- [Ficha de una página](docs/ficha-agente.md)
- [Diez casos de aceptación y guion de tres minutos](docs/pruebas-y-demo.md)
- [Instrucciones del asistente](agente/instrucciones.txt)
- [Workflow importable de n8n](n8n/apk-tuti.json)

## Encendido local en Windows

Requisitos: PHP 8.2 con PDO, mbstring y cURL, Python 3.11 o superior, n8n local y una credencial Gemini. Usa terminales PowerShell en la raíz del repositorio.

### 1. Base de datos

**En XAMPP**, inicia MySQL. En phpMyAdmin crea la base `vivanda_tuti` con `utf8mb4_unicode_ci`. Ejecuta el siguiente SQL con contraseñas propias:

```sql
CREATE DATABASE IF NOT EXISTS vivanda_tuti CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'tuti_app'@'127.0.0.1' IDENTIFIED BY 'CAMBIAR_APP';
CREATE USER 'tuti_lector'@'127.0.0.1' IDENTIFIED BY 'CAMBIAR_LECTOR';
GRANT SELECT, INSERT, UPDATE, CREATE, REFERENCES ON vivanda_tuti.* TO 'tuti_app'@'127.0.0.1';
GRANT SELECT ON vivanda_tuti.* TO 'tuti_lector'@'127.0.0.1';
```

Copia `config.example.php` a `config.local.php`. Para MariaDB, habilita las tres líneas de conexión con la credencial de `tuti_app`. Cambia el valor de `N8N_SECRET` por un token local propio. Ejecuta:

```powershell
C:\xampp\php\php.exe setup.php
```

Alternativa de laboratorio: conserva comentadas las tres líneas de conexión y el mismo comando creará SQLite en `var/vivanda.sqlite`. Usa el mismo motor tanto en PHP como en MCP. La semilla crea 20 productos, 20 órdenes, 15 lecturas, cuatro perfiles y las tareas de apertura y cierre. Los reportes y los registros de turno se generan con el uso.

### 2. Servidor MCP

```powershell
python -m pip install -r agente/requirements.txt
# Solo para MariaDB. Usa la cuenta que tiene SELECT.
$env:MCP_DB_NAME = 'vivanda_tuti'
$env:MCP_DB_USER = 'tuti_lector'
$env:MCP_DB_PASSWORD = 'TU_VALOR_LOCAL'
python agente/servidor_mcp.py
```

Para SQLite omite las tres variables. El servicio queda en `http://127.0.0.1:8000/mcp` con Streamable HTTP. Para una instancia MariaDB en otro puerto, define también `MCP_DB_PORT`. Se usan consultas parametrizadas y, en SQLite, una conexión abierta en modo de lectura.

### 3. n8n y Gemini

1. Inicia n8n en la misma máquina. Si ya lo tienes instalado, ejecuta `n8n start`. Si aún no lo tienes, instala una versión actual compatible con tu versión de Node.js o arráncala con `npx n8n`.
2. Importa `n8n/apk-tuti.json` desde la interfaz de n8n. El flujo usa los nodos [AI Agent](https://docs.n8n.io/integrations/builtin/cluster-nodes/root-nodes/n8n-nodes-langchain.agent/) y [MCP Client Tool](https://docs.n8n.io/integrations/builtin/cluster-nodes/sub-nodes/n8n-nodes-langchain.toolmcp/).
3. En **Webhook**, crea y selecciona una credencial **Header Auth** con nombre de encabezado `X-Tuti-Key` y el valor de `N8N_SECRET`. En **Gemini**, crea la credencial de Google AI Studio y elige un modelo Flash disponible en esa cuenta. Si editas el prompt, sincroniza `agente/instrucciones.txt` con **System Message** en **Agente Tuti**.
4. En **Herramientas Vivanda**, verifica **Streamable HTTP** y `http://127.0.0.1:8000/mcp`. Publica o activa el flujo y verifica que `N8N_WEBHOOK` en PHP use la URL de producción.
5. Prueba por el chat y abre **Executions** para ver qué herramienta eligió el agente. En caso de cuotas, cambia el modelo o la credencial en n8n según lo disponible en el equipo.

### 4. Aplicación web

```powershell
C:\xampp\php\php.exe -S 127.0.0.1:8765 -t public
```

Abre `http://127.0.0.1:8765`. Con Apache de XAMPP, apunta el `DocumentRoot` de un VirtualHost local a la carpeta `public`. Mantén `config.local.php` y `var` fuera del directorio público.

Perfiles de demostración: supervisor, reponedor, recepcion y jefe. Contraseña simulada común: `Tuti-demo-26`. Inicia un turno desde el panel. Los formularios de operación funcionan aunque n8n esté apagado.

Entra como **Jefe de tienda → Catálogo de productos** para registrar un código nuevo con nombre, stock inicial y precio. La aplicación guarda el registro en la tabla `productos`. En SQLite, el archivo es `var/vivanda.sqlite`; con MariaDB configurada, puedes ver la tabla en phpMyAdmin. El catálogo completo del chat lee la misma tabla y la búsqueda individual por MCP también verá los productos nuevos si PHP y MCP usan el mismo motor. Para cargar productos en la aplicación activa, utiliza el formulario. La semilla de `setup.php` se usa al inicializar una base vacía.

## Arquitectura y decisiones

```mermaid
flowchart LR
  B[Navegador] --> P[PHP y API operativa]
  P --> D[(MariaDB o SQLite)]
  P --> W[Webhook autenticado n8n]
  W --> A[AI Agent con memoria por turno]
  A --> G[Gemini API]
  A --> M[MCP Python Streamable HTTP]
  M --> D
  M --> R[Manuales simulados]
  P --> C[Confirmación de incidencia]
  C --> D
```

La guía final determina la integración PHP/MySQL y la Ruta A. La especificación previa aporta roles, validaciones y operaciones. El D0 aporta el problema, las historias y el uso de datos simulados. El diseño de una unidad anterior describe Laravel, Blade y una extensión vacía. Este repositorio arrancó vacío y se implementó en PHP con HTML y JavaScript sin dependencias de frontend. El servidor MCP de la sesión 4 tampoco estaba adjunto, así que se incluye una implementación nueva.

PHP envía a n8n el mensaje, el rol, el identificador de turno y una clave de conversación derivada de la sesión. Gemini selecciona herramientas. MCP recupera datos vigentes o fragmentos de tres manuales simulados mediante búsqueda léxica ponderada. La propuesta de incidencia es un mensaje estructurado. Al confirmar, PHP vuelve a validar el rol, la sesión y el turno, y guarda el resultado. El MCP queda en lectura.

El panel modela una alerta de refrigeración con lecturas simuladas. Una extensión futura puede recibir telemetría por MQTT o una API de ingestión que escriba en la base operativa. El MCP seguiría consultando las lecturas con la herramienta existente.

## Alcance de la demostración

El registro y cierre son por usuario. El jefe puede leer los reportes almacenados de los turnos cerrados. La recepción permite consultar la orden y contrastarla con la entrega física. El catálogo y los precios corresponden a datos de la demostración. Los procedimientos incluidos son material académico simulado. Para acreditar la entrega en clase, completa los resultados de las diez preguntas con una instancia n8n conectada a Gemini y compara cada dato contra phpMyAdmin.
