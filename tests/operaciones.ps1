param([string]$Url='http://127.0.0.1:8765', [switch]$ProbarConfirmacion)
$ErrorActionPreference='Stop'

function Call($action,$values=@{},$expected=200) {
    if (!$action) {
        return Invoke-RestMethod "$Url/api.php" -SessionVariable fresh | ForEach-Object {
            $script:session=$fresh
            $_
        }
    }
    $values.action=$action
    $r=Invoke-WebRequest "$Url/api.php" -WebSession $script:session -Method Post -ContentType 'application/json; charset=utf-8' -Body (ConvertTo-Json -Compress $values) -Headers @{'X-CSRF-Token'=$script:csrf} -SkipHttpErrorCheck
    if ($r.StatusCode -ne $expected) { throw "$action esperaba $expected y obtuvo $($r.StatusCode): $($r.Content)" }
    $result=$r.Content | ConvertFrom-Json
    if ($result.csrf) { $script:csrf=$result.csrf }
    $result
}
function Login($role) {
    $script:csrf=(Call '').csrf
    Call 'login' @{cuenta=$role;clave='Tuti-demo-26'}
}
function Check($condition,$label) {
    if (!$condition) { throw "Fallo: $label" }
    Write-Host "OK · $label"
}
$super=Login 'supervisor'
Check ($super.data.usuario.rol -eq 'supervisor') 'Autenticación y rol'
if ($super.data.turno) { $null=Call 'cerrar' }
$turn=(Call 'iniciar' @{fase='apertura'}).data.turno.id
$null=Call 'marcar' @{codigo='C01'} 404
$marked=Call 'marcar' @{codigo='A01'}
Check ($null -ne ($marked.data.tareas | Where-Object codigo -eq 'A01').fecha) 'Marca de apertura con hora'
$null=Call 'marcar' @{codigo='A01'} 409
$null=Call 'merma' @{codigo='P001';cantidad='1';detalle='Empaque deteriorado'} 403
$null=Call 'incidencia' @{categoria='equipamiento';detalle='Corto'} 400
$inc=Call 'incidencia' @{categoria='equipamiento';detalle='La vitrina S01 presenta una alerta de temperatura.'}
Check ($inc.id -gt 0 -and $inc.data.incidencias.Count -eq 1) 'Incidencia persistida y validación de permisos'

if ($ProbarConfirmacion) {
    $proposal=Call 'chat' @{mensaje='Registra una incidencia de equipamiento. La vitrina S01 presenta una alerta de temperatura.'}
    Check ($proposal.confirmacion -and $proposal.data.incidencias.Count -eq 1) 'Propuesta disponible sin guardar'
    $confirmed=Call 'confirmar' @{token=$proposal.confirmacion}
    Check ($confirmed.id -gt 0 -and $confirmed.data.incidencias.Count -eq 2) 'Confirmación guarda una incidencia'
    $null=Call 'confirmar' @{token=$proposal.confirmacion} 409
}

$null=Call 'cerrar'
$null=Call 'marcar' @{codigo='A02'} 409
$null=Call 'logout'
$rep=Login 'reponedor'
if ($rep.data.turno) { $null=Call 'cerrar' }
$null=Call 'iniciar' @{fase='cierre'}
$null=Call 'merma' @{codigo='P001';cantidad='1.5';detalle='Empaque deteriorado'} 400
$null=Call 'merma' @{codigo='ZZZZ';cantidad='2';detalle='Empaque deteriorado'} 404
$loss=Call 'merma' @{codigo='P001';cantidad='2';detalle='Dos empaques deteriorados'} 
Check ($loss.data.mermas[0].cantidad -eq 2) 'Merma válida y asociada al turno'
$null=Call 'cerrar'
$null=Call 'logout'
$head=Login 'jefe'
$report=($head.data.reportes | Where-Object turno_id -eq $turn).contenido
Check ($report -match 'Checklist: 1/3' -and $report -match 'S01') 'Reporte de cierre recuperado por jefatura'
$null=Call 'logout'
