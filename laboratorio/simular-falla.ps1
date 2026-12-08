<#
  Ejercicio del proyecto de aula 4.4: prueba E2E inicial, caída de una instancia del backend,
  observación (respuestas, controles de salud y registros), restablecimiento y repetición.
  Uso:  powershell -ExecutionPolicy Bypass -File .\simular-falla.ps1 [-Instancia backend-1]
  Requisito: el laboratorio arriba (docker compose up -d --build --wait).
#>
param([ValidateSet('backend-1', 'backend-2')][string]$Instancia = 'backend-1')
$ErrorActionPreference = 'Continue'
[Console]::OutputEncoding = [Text.Encoding]::UTF8
Set-Location $PSScriptRoot
$Base = 'http://127.0.0.1:8080/api'
$proyecto = 'laboratorio-ecommerce'

function Marca([string]$t) { Write-Output ''; Write-Output ('=' * 100); Write-Output ('[{0}] {1}' -f (Get-Date -Format 'HH:mm:ss'), $t); Write-Output ('=' * 100) }
function Estado {
    Write-Output '-- Contenedores (docker compose ps):'
    cmd /c "docker compose ps -a --format ""table {{.Service}}\t{{.State}}\t{{.Status}}"" 2>&1"
}
function SaludProxy([string]$Prefijo, [int]$Veces = 4) {
    Write-Output "-- GET /api/health a través de L1 ($Veces veces):"
    for ($i = 1; $i -le $Veces; $i++) {
        $rid = "$Prefijo-$i"
        $s = & curl.exe -s --max-time 10 -o NUL -D - -w '##%{http_code} %{time_total}' -H "X-Request-ID: $rid" "$Base/health"
        $u = ($s | Where-Object { $_ -like '##*' } | Select-Object -Last 1) -replace '##', ''
        $inst = ($s | Where-Object { $_ -match '^X-Backend-Instance:\s*(\S+)' } | ForEach-Object { $Matches[1] } | Select-Object -Last 1)
        Write-Output ('   {0}  {1,-16} HTTP {2,-3} s  instancia={3}' -f (Get-Date -Format 'HH:mm:ss.fff'), $rid, $u, $inst)
    }
}
function SaludDirecta([string]$Servicio) {
    $puerto = if ($Servicio -eq 'backend-1') { 3001 } else { 3002 }
    $r = cmd /c "docker compose exec -T $Servicio wget -qO- http://127.0.0.1:$puerto/api/health 2>&1"
    Write-Output ("-- Health directo de {0} (dentro del contenedor): {1}" -f $Servicio, (($r | Out-String).Trim()))
}
function HealthDocker([string]$Servicio) {
    $id = (cmd /c "docker compose ps -a -q $Servicio 2>NUL" | Select-Object -First 1)
    if (-not $id) { return 'sin contenedor' }
    $e = cmd /c "docker inspect -f ""{{.State.Status}} / health={{if .State.Health}}{{.State.Health.Status}}{{else}}-{{end}} / exit={{.State.ExitCode}}"" $id 2>&1"
    return ($e | Out-String).Trim()
}

$desde = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')
$inicioUnix = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
$otra = if ($Instancia -eq 'backend-1') { 'backend-2' } else { 'backend-1' }

Marca 'T0  ESTADO INICIAL'
Estado
SaludProxy 'salud-inicial'
SaludDirecta 'backend-1'; SaludDirecta 'backend-2'
& .\prueba-e2e.ps1 -Etiqueta 'inicial'
$e2eInicial = $LASTEXITCODE

Marca "T1  FALLO PROVOCADO: docker compose stop $Instancia"
$t1 = Get-Date
cmd /c "docker compose stop $Instancia 2>&1"
Write-Output ('   detenido en {0:N1} s' -f ((Get-Date) - $t1).TotalSeconds)

Marca 'T2  OBSERVACIÓN DURANTE EL FALLO'
Estado
Write-Output ("-- Estado Docker de {0}: {1}" -f $Instancia, (HealthDocker $Instancia))
Write-Output ("-- Estado Docker de {0}: {1}" -f $otra, (HealthDocker $otra))
SaludProxy 'salud-falla' 6
SaludDirecta $otra
& .\prueba-e2e.ps1 -Etiqueta 'falla'
$e2eFalla = $LASTEXITCODE
Write-Output ''
Write-Output '-- Registro de L1 durante el fallo (solicitudes con un intento fallido, upstream_status 502/504):'
cmd /c "docker compose logs --no-log-prefix --since $desde proxy 2>&1" | Select-String -Pattern 'upstream_status=50[24]' | ForEach-Object { '   ' + $_.Line }
Write-Output "-- Registro de $otra para la prueba 'falla' (líneas HTTP):"
cmd /c "docker compose logs --no-log-prefix --since $desde $otra 2>&1" | Select-String -Pattern '"requestId":"falla-' | Select-Object -First 4 | ForEach-Object { '   ' + $_.Line }

Marca "T3  RESTABLECIMIENTO: docker compose start $Instancia"
$t3 = Get-Date
cmd /c "docker compose start $Instancia 2>&1"
$id = (cmd /c "docker compose ps -a -q $Instancia 2>NUL" | Select-Object -First 1)
do {
    Start-Sleep -Milliseconds 500
    $h = (cmd /c "docker inspect -f ""{{.State.Health.Status}}"" $id 2>&1" | Out-String).Trim()
} while ($h -ne 'healthy' -and ((Get-Date) - $t3).TotalSeconds -lt 90)
Write-Output ('   {0} en estado {1} a los {2:N1} s de iniciarse' -f $Instancia, $h, ((Get-Date) - $t3).TotalSeconds)
Estado
cmd /c "docker compose logs --no-log-prefix --since $desde $Instancia 2>&1" | Select-String -Pattern 'escuchando|Nest application successfully started' | Select-Object -Last 1 | ForEach-Object { '-- Arranque: ' + $_.Line }

Marca 'T4  REPETICIÓN DE LA PRUEBA TRAS LA RECUPERACIÓN'
SaludProxy 'salud-recuperado' 6
SaludDirecta 'backend-1'; SaludDirecta 'backend-2'
& .\prueba-e2e.ps1 -Etiqueta 'recuperado'
$e2eRecuperado = $LASTEXITCODE

Marca 'CRONOLOGÍA SEGÚN DOCKER (eventos del proyecto)'
$finUnix = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
cmd /c "docker events --since $inicioUnix --until $finUnix --filter label=com.docker.compose.project=$proyecto --format ""{{.Time}}|{{.Action}}|{{index .Actor.Attributes \""com.docker.compose.service\""}}"" 2>&1" |
    Where-Object { $_ -match '^\d+\|' -and $_ -notmatch '\|exec_' } |
    ForEach-Object { $p = $_ -split '\|'; '   {0}  {1,-10} {2}' -f ([DateTimeOffset]::FromUnixTimeSeconds([long]$p[0]).ToLocalTime().ToString('HH:mm:ss')), $p[2], $p[1] }

Marca 'RESUMEN'
Write-Output ("   E2E inicial: {0} · E2E durante el fallo: {1} · E2E tras recuperar: {2}" -f `
    $(if ($e2eInicial -eq 0) { 'superada' } else { 'con fallos' }), $(if ($e2eFalla -eq 0) { 'superada' } else { 'con fallos' }), $(if ($e2eRecuperado -eq 0) { 'superada' } else { 'con fallos' }))
$lineas = cmd /c "docker compose logs --no-log-prefix --since $desde proxy 2>&1" | Select-String -Pattern 'rid='
$conReintento = @($lineas | Where-Object { $_.Line -match 'upstream_status=50[24],' }).Count
$errores5xx = @($lineas | Where-Object { $_.Line -match '" 5\d\d ' }).Count
Write-Output ("   Solicitudes por L1: {0} · con reintento en la otra instancia: {1} · 5xx entregados al cliente: {2}" -f $lineas.Count, $conReintento, $errores5xx)
