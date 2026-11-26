# Opciones para el proyecto final

## 1. Asistente Inteligente de Operaciones de Tienda Vivanda

1. **Problema.** Las tareas, mermas e incidencias quedan dispersas en registros de papel; supervisión pierde la trazabilidad del turno.
2. **MCP.** Catálogo, existencias, precios, órdenes por proveedor y lecturas de refrigeración simuladas.
3. **RAG.** Manuales de apertura y cierre, limpieza, recepción, mermas y alertas de vitrina.
4. **Herramientas y APIs.** n8n, Gemini API, API PHP de turnos y bitácora, herramientas MCP de consulta y propuesta de incidencia con confirmación.
5. **IoT.** Lecturas simuladas de vitrinas con umbral y marca de tiempo. Una pasarela MQTT podría cargar lecturas reales en una futura integración.
6. **Viabilidad.** Alta para una tienda y cuatro perfiles. Permite presentar una consulta de datos, una de procedimiento y una acción en la misma demo.

## 2. Asistente de Cadena de Frío

1. **Problema.** Las desviaciones de refrigeración se detectan tarde o quedan sin seguimiento.
2. **MCP.** Catálogo de equipos, lecturas, umbrales simulados y estado de alertas.
3. **RAG.** Manuales de inspección, respuesta a alarmas y escalamiento de fallas.
4. **Herramientas y APIs.** Gemini API, consulta de últimas lecturas y tendencias, y API interna para proponer una inspección.
5. **IoT.** Publicar telemetría simulada en MQTT y procesarla en n8n mediante un disparador.
6. **Viabilidad.** Alta si se simula un equipo por zona. La pasarela física puede incorporarse después.

## 3. Asistente de Recepción de Mercadería

1. **Problema.** Las entregas pueden tener unidades faltantes o productos dañados que se detectan después de aceptarlas.
2. **MCP.** Órdenes, proveedores ficticios, SKU, cantidades esperadas y entregas de prueba.
3. **RAG.** Guías de recepción, criterios de rechazo y procedimiento para documentar diferencias.
4. **Herramientas y APIs.** Gemini API, consulta de órdenes y API interna para calcular diferencias y proponer un registro de recepción.
5. **IoT.** Balanza o lector de códigos que envíen lecturas simuladas al puesto de recepción.
6. **Viabilidad.** Muy alta con veinte órdenes cortas. La diferencia se comprueba con datos deterministas en vivo.

## 4. Asistente de Reposición y Mermas

1. **Problema.** La reposición es tardía y el motivo de la merma no siempre llega al cierre.
2. **MCP.** Stock por SKU, precios, categorías, fechas de vencimiento simuladas y mínimos de exhibición.
3. **RAG.** Guías de rotación, etiquetado, retiro de productos y registro de mermas.
4. **Herramientas y APIs.** Gemini API, búsqueda de productos, listado de faltantes y API de registro de una merma confirmada.
5. **IoT.** Sensor de peso simulado para estimar unidades en una góndola.
6. **Viabilidad.** Muy alta. Un catálogo de veinte SKU basta para demostrar búsquedas, alertas y trazabilidad.

**Recomendación.** Desarrollar la opción 1. Recupera el problema y los perfiles definidos por el equipo en el D0. Se puede demostrar con datos simulados rápidamente y aprovecha el mismo catálogo para stock, recepción y mermas. Refrigeración proporciona un escenario adicional para combinar una lectura MCP, una guía RAG y una incidencia confirmada.
