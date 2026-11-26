"""Herramientas de lectura para APK-TUTI 2.0."""
from contextlib import closing
from datetime import datetime, timedelta, timezone
from pathlib import Path
import os
import re
import sqlite3
import unicodedata

from mcp.server.fastmcp import FastMCP

ROOT = Path(__file__).resolve().parent
mcp = FastMCP("APK-TUTI 2.0", host="127.0.0.1", port=int(os.getenv("MCP_PORT", "8000")),
              stateless_http=True, json_response=True)


def consultar(query: str, params: tuple = ()) -> list[dict]:
    if os.getenv("MCP_DB_NAME"):
        import mysql.connector

        with closing(mysql.connector.connect(
            host=os.getenv("MCP_DB_HOST", "127.0.0.1"),
            port=int(os.getenv("MCP_DB_PORT", "3306")),
            user=os.environ["MCP_DB_USER"],
            password=os.environ["MCP_DB_PASSWORD"],
            database=os.environ["MCP_DB_NAME"],
            connection_timeout=3,
        )) as conn, closing(conn.cursor(dictionary=True)) as cursor:
            cursor.execute(query.replace("?", "%s"), params)
            return cursor.fetchall()

    db_file = ROOT.parent / "var" / "vivanda.sqlite"
    with closing(sqlite3.connect(db_file.as_uri() + "?mode=ro", uri=True, timeout=3)) as conn:
        conn.row_factory = sqlite3.Row
        return [dict(row) for row in conn.execute(query, params)]


@mcp.tool()
def buscar_producto(termino: str) -> dict:
    """Busca por código o nombre parcial cuando preguntan por stock o precio. Devuelve hasta 20 productos simulados."""
    termino = termino.strip()
    if not 2 <= len(termino) <= 100:
        return {"error": "Usa un código o un nombre de 2 a 100 caracteres."}
    escaped = termino.lower().replace("!", "!!").replace("%", "!%").replace("_", "!_")
    rows = consultar(
        "SELECT codigo,nombre,stock,precio FROM productos "
        "WHERE LOWER(codigo)=? OR LOWER(nombre) LIKE ? ESCAPE '!' ORDER BY nombre LIMIT 20",
        (termino.lower(), f"%{escaped}%"),
    )
    for row in rows:
        row["precio_pen"] = f'{row.pop("precio"):.2f}'
    timestamp = datetime.now(timezone(timedelta(hours=-5))).strftime("%d/%m/%Y %H:%M:%S")
    return {"termino": termino, "productos": rows, "consulta_lima": timestamp}


@mcp.tool()
def consultar_orden(codigo: str) -> dict:
    """Consulta una orden de recepción demo por identificador como OC-001. Incluye proveedor, fechas y cantidades esperadas."""
    code = codigo.strip().upper()
    orders = consultar("SELECT codigo,proveedor,emision,entrega FROM ordenes WHERE codigo=?", (code,))
    if not orders:
        return {"encontrada": False, "codigo": code}
    lines = consultar(
        "SELECT p.codigo,p.nombre,l.cantidad FROM lineas l JOIN productos p ON p.codigo=l.producto_id "
        "WHERE l.orden_id=? ORDER BY p.nombre LIMIT 20", (code,)
    )
    return {"encontrada": True, "orden": orders[0], "productos": lines}


@mcp.tool()
def consultar_sensor(codigo: str) -> dict:
    """Consulta una lectura IoT simulada por código como S01. Úsala para temperatura de una vitrina o alertas de refrigeración."""
    rows = consultar("SELECT codigo,ubicacion,celsius,maximo,fecha FROM sensores WHERE codigo=?", (codigo.strip().upper(),))
    if not rows:
        return {"encontrado": False}
    row = rows[0]
    row["celsius"] = float(row["celsius"])
    row["maximo"] = float(row["maximo"])
    row["alerta"] = row["celsius"] > row["maximo"]
    return {**row, "simulado": True}


def terms(text: str) -> set[str]:
    stripped = "".join(char for char in unicodedata.normalize("NFKD", text.lower()) if not unicodedata.combining(char))
    stop = {"para", "como", "cual", "cuales", "debo", "puedo", "quien", "cuando", "donde", "tengo", "hacer", "guia", "procedimiento", "pasos"}
    return set(re.findall(r"[a-z]{3,}", stripped)) - stop


@mcp.tool()
def buscar_procedimiento(pregunta: str) -> list[dict]:
    """Recupera extractos citables de manuales simulados sobre apertura, recepción, refrigeración, mermas y cierre."""
    tokens = terms(pregunta[:1000])
    hits = []
    for file in sorted((ROOT / "manuales").glob("*.md")):
        for section in file.read_text(encoding="utf-8").split("\n## ")[1:]:
            title, _, body = section.partition("\n")
            score = 3 * len(tokens & terms(title)) + len(tokens & terms(body))
            if score:
                hits.append((score, {"fuente": file.name, "seccion": title, "extracto": body.strip()}))
    return [item for _, item in sorted(hits, key=lambda hit: -hit[0])[:3]]


@mcp.tool()
def preparar_incidencia(categoria: str, detalle: str) -> dict:
    """Valida y prepara una propuesta de incidencia para confirmación humana. No guarda datos."""
    category = categoria.strip().lower()
    description = detalle.strip()
    if category not in {"infraestructura", "equipamiento", "abastecimiento", "seguridad", "clima"}:
        return {"error": "Indica una categoría operativa válida."}
    if not 10 <= len(description) <= 1000:
        return {"error": "La descripción debe tener entre 10 y 1000 caracteres."}
    return {"accion": "proponer_incidencia", "categoria": category, "detalle": description}


if __name__ == "__main__":
    mcp.run(transport="streamable-http")
