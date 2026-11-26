# Ficha del agente · Asistente ViviBot

**Proyecto** APK-TUTI 2.0 · Asistente Inteligente de Operaciones de Tienda Vivanda  
**Usuarios** Supervisión, reposición, recepción y jefatura de una tienda simulada.

1. **¿Cuánto stock queda de arroz y cuál es su precio?** `buscar_producto` consulta `productos` por nombre o código.
2. **¿Qué incluye la orden OC-001?** `consultar_orden` lee `ordenes`, `lineas` y `productos`.
3. **¿Qué temperatura tiene la vitrina S01?** `consultar_sensor` lee `sensores` y determina si la lectura supera su umbral de demostración.
4. **¿Qué hago ante una alerta de temperatura?** `buscar_procedimiento` recupera el extracto pertinente de los manuales y el Asistente ViviBot cita el archivo y la sección.
5. **¿Puedes registrar una incidencia de equipamiento?** `preparar_incidencia` valida una propuesta. Solo un supervisor con turno activo puede confirmarla. PHP realiza el registro de la incidencia y devuelve su identificador.

**Tono** Español claro y breve. Precios en soles con dos decimales. Fechas y horas de Lima.

**Límites** Datos académicos simulados. Rechaza cambios de catálogo, eliminación de registros, extracción de datos personales y consultas ajenas a operaciones. Las respuestas sobre datos y procedimientos dependen del resultado de las herramientas.

**Integración** Chat web → PHP → n8n → Gemini y MCP. Memoria por rol y sesión de turno. Fuentes operativas y documentales consultadas en lectura.

**Equipo** CHAUPIN SOTA JUAN PEDRO · FLORES SAUÑE HUGO ANGEL · HUAMAN HUARACA MARIA MELINA · SANCHEZ MEDRANO ALONDRA DE JESUS
