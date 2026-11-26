param([string]$Url='http://127.0.0.1:8000/mcp')
$ErrorActionPreference='Stop'
$headers=@{Accept='application/json, text/event-stream'}
function Rpc($method,$params=@{},$id=1) {
    $body=ConvertTo-Json -Depth 8 -Compress @{jsonrpc='2.0';id=$id;method=$method;params=$params}
    $response=Invoke-RestMethod $Url -Method Post -Headers $headers -ContentType 'application/json' -Body $body
    if ($response.error -or $response.result.isError) { throw (ConvertTo-Json -Depth 8 $response) }
    $response.result
}
function Tool($name,$arguments) {
    $result=Rpc 'tools/call' @{name=$name;arguments=$arguments}
    if ($result.structuredContent) { return $result.structuredContent }
    $result.content | ForEach-Object { $_.text | ConvertFrom-Json }
}
function Check($condition,$label) {
    if (!$condition) { throw "Fallo: $label" }
    Write-Host "OK · $label"
}
$init=Rpc 'initialize' @{protocolVersion='2025-03-26';capabilities=@{};clientInfo=@{name='apk-tuti-pruebas';version='1'}}
$headers['MCP-Protocol-Version']=$init.protocolVersion
$names=(Rpc 'tools/list').tools.name
Check ($names.Count -eq 5 -and $names -contains 'buscar_procedimiento') 'MCP HTTP anuncia cinco herramientas'
$stock=Tool 'buscar_producto' @{termino='ARROZ'}
Check ($stock.productos[0].stock -eq 42 -and $stock.productos[0].precio_pen -eq '8.90') 'Stock y precio de P001'
$missing=Tool 'buscar_producto' @{termino='Fruta galactica'}
Check ($missing.productos.Count -eq 0) 'Producto inexistente'
$order=Tool 'consultar_orden' @{codigo='OC-001'}
Check ($order.orden.proveedor -eq 'Andes Demo' -and $order.productos[0].cantidad -eq 24) 'Orden OC-001'
$sensor=Tool 'consultar_sensor' @{codigo='S01'}
Check ($sensor.alerta -and [double]$sensor.celsius -eq 7.2 -and [double]$sensor.maximo -eq 5) 'Alerta simulada S01'
$rag=Tool 'buscar_procedimiento' @{pregunta='Que hago ante una alerta de temperatura de la vitrina?'}
$sources = if ($rag.result) { $rag.result } else { $rag }
Check (@($sources)[0].fuente -eq 'refrigeracion.md') 'RAG recupera el manual de refrigeración'
$draft=Tool 'preparar_incidencia' @{categoria='equipamiento';detalle='Alerta de temperatura de la vitrina S01.'}
Check ($draft.accion -eq 'proponer_incidencia' -and $draft.categoria -eq 'equipamiento') 'Preparación de una incidencia'
