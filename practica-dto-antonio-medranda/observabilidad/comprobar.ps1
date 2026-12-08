# Práctica 4.4 – Comprobaciones de observabilidad (grupo 6) y resiliencia (grupo 7).
# Ejecutar desde la carpeta observabilidad, con el entorno levantado (docker compose up -d --build):
#   powershell -ExecutionPolicy Bypass -File .\comprobar.ps1 -Parte BaseDatos   -> /api/health y /api/ready antes, durante y después de detener PostgreSQL
#   powershell -ExecutionPolicy Bypass -File .\comprobar.ps1 -Parte Instancias  -> balanceo, caída de api-a y recuperación
# Cada solicitud lleva su propio X-Correlation-ID para buscarla después en los registros.
param([ValidateSet('BaseDatos', 'Instancias')][string]$Parte = 'BaseDatos')

[Console]::OutputEncoding = [Text.Encoding]::UTF8
Set-Location $PSScriptRoot
$nombres = @{ '172.29.20.13:8001' = 'api-a'; '172.29.20.23:8002' = 'api-b' }
$script:filas = @()
# Los registros se leen solo desde el inicio de esta ejecución (docker compose logs --since).
$desde = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')

function Titulo([string]$texto) {
    Write-Host ''
    Write-Host "== $texto ==" -ForegroundColor Cyan
}

function Comando([string]$comando) {
    Write-Host "> $comando" -ForegroundColor Yellow
    $salida = (cmd /c "$comando 2>&1" | Out-String).TrimEnd()
    if ($salida) { Write-Host $salida }
}

# Una solicitud al proxy con curl.exe: código HTTP, tiempo total, instancia del cuerpo y nodo elegido por NGINX.
function Llamar([string]$ruta, [string]$cid, [string]$metodo = 'GET') {
    $argumentos = @('-s', '-D', '-', '-X', $metodo, '-H', "X-Correlation-ID: $cid", '-H', 'Accept: application/json', '--max-time', '15', '-w', '\n@@%{http_code} %{time_total}')
    if ($metodo -eq 'POST') {
        $json = Join-Path $env:TEMP 'login-invalido.json'
        [IO.File]::WriteAllText($json, '{"email":"nadie@demo.test","password":"no-es-real"}')
        $argumentos += @('-H', 'Content-Type: application/json', '--data-binary', "@$json")
    }
    $salida = (& curl.exe @argumentos "http://localhost:8080$ruta") -join "`n"
    $m = [regex]::Match($salida, '@@(\d{3}) ([\d.]+)\s*$')
    $codigo = $m.Groups[1].Value
    $tiempo = '{0:N3} s' -f [double]::Parse($m.Groups[2].Value, [Globalization.CultureInfo]::InvariantCulture)
    $instancia = [regex]::Match($salida, '"instancia":"([^"]*)"').Groups[1].Value
    if (-not $instancia) { $instancia = '-' }
    $upstream = [regex]::Match($salida, '(?im)^X-Upstream:\s*(.+?)\s*$').Groups[1].Value
    $nodos = ($upstream -split ',\s*' | Where-Object { $_ } | ForEach-Object { if ($nombres.ContainsKey($_)) { $nombres[$_] } else { $_ } }) -join ' -> '
    $detalle = ''
    if ($ruta -eq '/api/ready') { $detalle = [regex]::Match($salida, '"base_datos":"([^"]*)"').Groups[1].Value }
    $color = 'Green'
    if ($codigo -ge 500) { $color = 'Red' } elseif ($codigo -ge 400) { $color = 'DarkYellow' }
    Write-Host ('  {0,-22} {1,-5} {2,-16} {3,4}  {4,8}  {5,-6} {6,-16} {7}' -f $cid, $metodo, $ruta, $codigo, $tiempo, $instancia, $nodos, $detalle) -ForegroundColor $color
    $script:filas += [pscustomobject]@{ cid = $cid; ruta = $ruta; codigo = $codigo; instancia = $instancia }
}

function Encabezado {
    Write-Host ('  {0,-22} {1,-5} {2,-16} {3,4}  {4,8}  {5,-6} {6,-16} {7}' -f 'X-Correlation-ID', 'MET.', 'ruta', 'HTTP', 'tiempo', 'inst.', 'NGINX eligió', 'base') -ForegroundColor DarkGray
}

function Esperar-Sano([string]$servicio) {
    for ($i = 0; $i -lt 40; $i++) {
        $estado = (cmd /c "docker compose ps $servicio --format {{.Health}} 2>&1" | Out-String).Trim()
        if ($estado -eq 'healthy') { return }
        Start-Sleep -Seconds 1
    }
}

Titulo 'Estado de los contenedores'
Comando 'docker compose ps --format "table {{.Service}}\t{{.Status}}\t{{.Ports}}"'

if ($Parte -eq 'BaseDatos') {
    Titulo 'G6-1 ANTES: PostgreSQL funcionando (3 llamadas a cada endpoint)'
    Encabezado
    1..3 | ForEach-Object { Llamar '/api/health' "obs-antes-health-$_" }
    1..3 | ForEach-Object { Llamar '/api/ready' "obs-antes-ready-$_" }

    Titulo 'G6-2 DURANTE: se detiene PostgreSQL de forma controlada'
    Comando 'docker compose stop postgres'
    Encabezado
    1..3 | ForEach-Object { Llamar '/api/health' "obs-durante-health-$_" }
    1..3 | ForEach-Object { Llamar '/api/ready' "obs-durante-ready-$_" }

    Titulo 'G6-3 DESPUÉS: se restaura PostgreSQL'
    Comando 'docker compose start postgres'
    Esperar-Sano 'postgres'
    Encabezado
    1..3 | ForEach-Object { Llamar '/api/health' "obs-despues-health-$_" }
    1..3 | ForEach-Object { Llamar '/api/ready' "obs-despues-ready-$_" }

    Titulo 'G6-4 Correlación: la misma solicitud en el proxy y en la instancia que la atendió'
    Comando "docker compose logs --since $desde proxy api-a api-b | findstr /C:obs-durante-ready-1"
}
else {
    Titulo 'G7-1 Configuración del proxy'
    Comando 'docker compose exec -T proxy nginx -t'

    Titulo 'G7-2 Dos instancias activas: 10 solicitudes al proxy'
    Encabezado
    1..10 | ForEach-Object { Llamar '/api/health' ('lb-normal-{0:D2}' -f $_) }
    $conteo = $script:filas | Where-Object { $_.cid -like 'lb-normal-*' } | Group-Object instancia | ForEach-Object { "$($_.Name): $($_.Count)" }
    Write-Host "  Respondieron -> $($conteo -join ', ')" -ForegroundColor Cyan

    Titulo 'G7-3 Se detiene api-a'
    Comando 'docker compose stop api-a'
    Write-Host '  Dos POST (credenciales inválidas a propósito). Si la conexión con api-a falla antes de enviarlo, NGINX lo pasa a api-b' -ForegroundColor DarkGray
    Encabezado
    1..2 | ForEach-Object { Llamar '/api/auth/login' "lb-caida-post-$_" 'POST' }
    Write-Host '  GET mientras api-a está apartada (fail_timeout 10 s): todo va a api-b' -ForegroundColor DarkGray
    1..6 | ForEach-Object { Llamar '/api/health' "lb-caida-get-$_" }
    Write-Host '  Se esperan 11 s: NGINX vuelve a probar api-a (con peso reducido); al fallar, reintenta el GET en api-b' -ForegroundColor DarkGray
    Start-Sleep -Seconds 11
    1..4 | ForEach-Object { Llamar '/api/health' "lb-reintento-get-$_" }

    Titulo 'G7-4 Se restaura api-a y se comprueba la recuperación'
    Comando 'docker compose start api-a'
    Esperar-Sano 'api-a'
    Start-Sleep -Seconds 11
    Encabezado
    1..10 | ForEach-Object { Llamar '/api/health' ('lb-recuperado-{0:D2}' -f $_) }
    $conteo = $script:filas | Where-Object { $_.cid -like 'lb-recuperado-*' } | Group-Object instancia | ForEach-Object { "$($_.Name): $($_.Count)" }
    Write-Host "  Respondieron -> $($conteo -join ', ')" -ForegroundColor Cyan

    Titulo 'G7-5 Registro del proxy: la solicitud reintentada pasó por las dos instancias'
    Comando "docker compose logs --since $desde proxy | findstr /C:lb-caida-post /C:lb-reintento-get"
}
