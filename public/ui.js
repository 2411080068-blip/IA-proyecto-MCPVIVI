'use strict';
const byId = id => document.getElementById(id);
let csrf = '';
let current = null;
let timer;
function notice(text) {
    byId('notice').textContent = text;
    byId('notice').hidden = false;
    clearTimeout(timer);
    timer = setTimeout(() => { byId('notice').hidden = true; }, 6000);
}
function node(tag, text, className) {
    const el = document.createElement(tag);
    if (text != null) el.textContent = text;
    if (className) el.className = className;
    return el;
}
async function request(action, values = {}) {
    const options = action ? {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf},
        body: JSON.stringify({action, ...values}),
    } : {};
    const response = await fetch('api.php', options);
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'No se pudo completar la operación.');
    if (result.csrf) csrf = result.csrf;
    return result;
}
async function run(action, values, onSuccess, button) {
    if (button) button.disabled = true;
    try {
        const result = await request(action, values);
        if (result.data) render(result.data, result.chat, result.confirmacion);
        onSuccess?.(result);
    } catch (error) {
        notice(error.message);
    } finally {
        if (button) button.disabled = false;
    }
}
function form(id, action, success) {
    byId(id).addEventListener('submit', event => {
        event.preventDefault();
        const values = Object.fromEntries(new FormData(event.currentTarget));
        run(action, values, success, event.submitter);
    });
}
function render(data, chat = [], proposal = null) {
    current = data;
    byId('login').hidden = Boolean(data);
    byId('workspace').hidden = !data;
    if (!data) return;
    const {usuario, turno, tareas, incidencias, mermas, reportes, productos, sensores} = data;
    byId('saludo').textContent = usuario.nombre;
    byId('turno-info').textContent = turno ? 'Turno #' + turno.id + ' · ' + turno.fase + ' · Desde ' + turno.inicio : 'Sin turno activo';
    byId('total-tareas').textContent = tareas.filter(task => task.fecha).length + ' / ' + tareas.length;
    byId('total-incidencias').textContent = incidencias.length;
    byId('total-mermas').textContent = mermas.reduce((total, loss) => total + Number(loss.cantidad), 0);
    byId('start-shift').hidden = Boolean(turno);
    byId('close-shift').hidden = !turno;
    byId('incident').hidden = !turno || usuario.rol !== 'supervisor';
    byId('loss').hidden = !turno || usuario.rol !== 'reponedor';
    byId('reports').hidden = usuario.rol !== 'jefe';
    byId('catalog').hidden = usuario.rol !== 'jefe';
    byId('catalog-list').replaceChildren(...data.catalogo.map(product => {
        const row = node('div', null, 'row');
        row.append(node('span', product.codigo + ' · ' + product.nombre),
            node('small', product.stock + ' un. · S/ ' + Number(product.precio).toFixed(2)));
        return row;
    }));
    byId('tasks').replaceChildren(...tareas.map(task => {
        const row = node('div', null, 'row');
        const summary = node('div', task.codigo + ' · ' + task.nombre);
        summary.append(node('small', task.fecha ? 'Validada · ' + task.fecha : 'Pendiente'));
        row.append(summary);
        if (usuario.rol === 'supervisor' && !task.fecha) {
            const button = node('button', 'Validar', 'outline');
            button.addEventListener('click', () => run('marcar', {codigo: task.codigo}, null, button));
            row.append(button);
        }
        return row;
    }));
    const previous = byId('products').value;
    byId('products').replaceChildren(...productos.map(product => new Option(product.codigo + ' · ' + product.nombre, product.codigo)));
    if (productos.some(product => product.codigo === previous)) byId('products').value = previous;
    const events = [
        ...incidencias.map(item => ({...item, label: 'Incidencia #' + item.id + ' · ' + item.categoria})),
        ...mermas.map(item => ({...item, label: 'Merma #' + item.id + ' · ' + item.codigo + ' × ' + item.cantidad})),
    ].sort((a, b) => b.fecha.localeCompare(a.fecha));
    byId('events').replaceChildren(...events.map(item => {
        const row = node('div', null, 'row');
        const detail = node('div', item.label);
        detail.append(node('small', item.detalle + ' · ' + item.fecha));
        row.append(detail);
        return row;
    }));
    if (!events.length) byId('events').append(node('p', 'Sin registros en este turno.'));
    byId('report-list').replaceChildren(...reportes.map(report => {
        const detail = node('details');
        detail.append(node('summary', 'Turno #' + report.turno_id), node('pre', report.contenido));
        return detail;
    }));
    if (!reportes.length) byId('report-list').append(node('p', 'Todavía no hay turnos cerrados.'));
    const readings = sensores.map(sensor => {
        const alarm = Number(sensor.celsius) > Number(sensor.maximo);
        const row = node('div', null, 'row');
        const label = node('div', sensor.codigo + ' · ' + sensor.ubicacion);
        label.append(node('small', 'Lectura · ' + sensor.fecha + ' · Umbral ' + sensor.maximo + ' °C'));
        row.append(label, node('strong', sensor.celsius + ' °C' + (alarm ? ' · Alerta' : ''), alarm ? 'alert' : ''));
        return row;
    });
    const more = node('details');
    more.append(node('summary', 'Ver otras lecturas'), ...readings.slice(1));
    byId('sensors').replaceChildren(...readings.slice(0, 1), more);
    byId('messages').replaceChildren(node('p', 'Hola, soy el Asistente ViviBot. Puedo ayudarte con el catálogo, las órdenes, la refrigeración y los procedimientos de tienda.', 'message'));
    for (const message of chat) {
        const bubble = node('p', message.texto, 'message' + (message.quien === 'Tú' ? ' self' : ''));
        if (proposal && proposal === message.confirmacion) {
            const button = node('button', 'Confirmar incidencia');
            button.addEventListener('click', () => run('confirmar', {token: proposal}, null, button));
            bubble.append(button);
        }
        byId('messages').append(bubble);
    }
    byId('messages').scrollTop = byId('messages').scrollHeight;
}
form('access', 'login', () => byId('access').reset());
form('start-shift', 'iniciar', () => notice('Turno iniciado.'));
form('incident', 'incidencia', result => { byId('incident').reset(); notice('Incidencia #' + result.id + ' registrada.'); });
form('loss', 'merma', () => { byId('loss').reset(); notice('Merma registrada.'); });
form('new-product', 'producto', result => {
    byId('new-product').reset();
    notice('Producto ' + result.codigo + ' agregado.');
});
form('chat', 'chat', () => byId('chat').reset());
byId('close-shift').onclick = event => {
    if (current?.turno && window.confirm('¿Cerrar el turno y guardar el reporte?')) run('cerrar', {}, () => notice('Turno cerrado.'), event.currentTarget);
};
byId('logout').onclick = async event => {
    await run('logout', {}, async () => {
        const result = await request();
        render(result.data);
    }, event.currentTarget);
};
byId('suggestions').addEventListener('click', event => {
    if (event.target.matches('button')) {
        byId('mensaje').value = event.target.textContent;
        byId('mensaje').focus();
    }
});
request().then(result => render(result.data, result.chat, result.confirmacion)).catch(error => notice(error.message));
