# Práctica 4.3 – Comprobaciones del entorno de 5 nodos.
# Ejecutar desde la carpeta entorno, con el entorno levantado (docker compose up -d --build):
#   powershell -ExecutionPolicy Bypass -File .\comprobar.ps1           -> resultado normal
#   powershell -ExecutionPolicy Bypass -File .\comprobar.ps1 -Fallos   -> casos de fallo
# Cada paso muestra el comando, su salida y si el resultado es el esperado.
param([switch]$Fallos)

[Console]::OutputEncoding = [Text.Encoding]::UTF8
Set-Location $PSScriptRoot
$script:errores = 0

function Titulo([string]$texto) {
    Write-Host ''
    Write-Host "== $texto ==" -ForegroundColor Cyan
}

# Ejecuta el comando con cmd para que la salida de error (nginx -t, nc) se muestre como texto normal.
function Probar([string]$comando, [string]$esperado, [scriptblock]$cumple) {
    Write-Host "> $comando" -ForegroundColor Yellow
    $salida = (cmd /c "$comando 2>&1" | Out-String).TrimEnd()
    $codigo = $LASTEXITCODE
    if ($salida) { Write-Host $salida }
    if (& $cumple $salida $codigo) {
        Write-Host "   [OK] $esperado" -ForegroundColor Green
    } else {
        Write-Host "   [X] se esperaba: $esperado" -ForegroundColor Red
        $script:errores++
    }
}

function Esperar-Sano([string]$servicio) {
    cmd /c "docker compose up -d --wait $servicio 2>&1" | Out-Null
}

if (-not $Fallos) {
    Titulo '1. Los cinco nodos (solo el proxy publica un puerto, y solo en 127.0.0.1)'
    Probar 'docker compose ps --format "table {{.Service}}\t{{.Status}}\t{{.Ports}}"' `
        '5 servicios; el único puerto publicado es 127.0.0.1:8080' `
        { param($s, $c) ($s -match '127\.0\.0\.1:8080->8080') -and ([regex]::Matches($s, '->').Count -eq 1) }

    Titulo '2. Desde el proxy (L1): el backend (L3) responde por la red interna'
    Probar 'docker compose exec -T proxy wget -qO- http://backend:8000/api/health' `
        'status ok y base_datos ok (pgsql)' `
        { param($s, $c) $s -match '"base_datos":"ok"' }

    Titulo '3. Validar y recargar la configuración de NGINX'
    Probar 'docker compose exec -T proxy nginx -t' 'syntax is ok / test is successful' `
        { param($s, $c) $c -eq 0 -and $s -match 'test is successful' }
    Probar 'docker compose exec -T proxy nginx -s reload' 'recarga sin cortar las conexiones' `
        { param($s, $c) $c -eq 0 }

    Titulo '4. GET /api/health a través del proxy, desde el equipo'
    Probar 'curl.exe -s -i http://localhost:8080/api/health' 'HTTP 200 con X-Request-ID, sin X-Powered-By' `
        { param($s, $c) $s -match '200 OK' -and $s -match 'X-Request-ID' -and $s -notmatch 'X-Powered-By' }

    Titulo '5. Desde el cliente (L2): accesos permitidos, siempre por el proxy'
    Probar 'docker compose exec -T cliente curl -s -w "\nHTTP %{http_code}\n" http://proxy:8080/api/health' 'HTTP 200' `
        { param($s, $c) $s -match 'HTTP 200' }
    Probar 'docker compose exec -T cliente curl -s -w "\nHTTP %{http_code}\n" http://proxy:8080/archivos/catalogo/audifonos-bluetooth.txt' 'HTTP 200 (servidor de archivos L5)' `
        { param($s, $c) $s -match 'HTTP 200' }
    Probar 'docker compose exec -T cliente curl -s -w "\nHTTP %{http_code}\n" http://proxy:8080/api/pedidos' 'HTTP 401: llega al backend, que exige token' `
        { param($s, $c) $s -match 'HTTP 401' }

    Titulo '6. Desde el cliente (L2): accesos bloqueados'
    Probar 'docker compose exec -T cliente nc -zv -w 3 postgres 5432' 'falla: el nombre postgres no existe en la red pública' `
        { param($s, $c) $c -ne 0 }
    Probar 'docker compose exec -T cliente nc -zv -w 3 172.28.20.14 5432' 'falla: tampoco por IP (timed out)' `
        { param($s, $c) $c -ne 0 }
    Probar 'docker compose exec -T cliente curl -sS --max-time 3 http://172.28.20.13:8000/api/health' 'falla: el backend no se alcanza sin pasar por el proxy' `
        { param($s, $c) $c -ne 0 }
    Probar 'docker compose exec -T cliente curl -s -o /dev/null -w "HTTP %{http_code}\n" -X DELETE http://proxy:8080/archivos/catalogo/audifonos-bluetooth.txt' 'HTTP 403: el proxy solo permite leer archivos' `
        { param($s, $c) $s -match 'HTTP 403' }
    Probar 'docker compose port postgres 5432' ':0 = el 5432 no está publicado en el equipo' `
        { param($s, $c) $s -match '^:0$' }
}
else {
    Titulo 'F1. Error de sintaxis en proxy.conf: nginx -t lo detecta antes de recargar'
    $archivo = Join-Path $PSScriptRoot 'nginx\proxy.conf'
    $original = [IO.File]::ReadAllText($archivo)
    $utf8 = New-Object System.Text.UTF8Encoding($false)
    try {
        [IO.File]::WriteAllText($archivo, $original.Replace('proxy_connect_timeout 3s;', 'proxy_connect_timeout 3s'), $utf8)
        Write-Host '(se quitó el ";" de proxy_connect_timeout)' -ForegroundColor DarkGray
        Probar 'docker compose exec -T proxy nginx -t' 'test failed, con el archivo y la línea' `
            { param($s, $c) $c -ne 0 -and $s -match 'test failed' }
        Probar 'docker compose exec -T cliente curl -s -o /dev/null -w "HTTP %{http_code}\n" http://proxy:8080/api/health' 'HTTP 200: sin recargar, sigue la configuración anterior' `
            { param($s, $c) $s -match 'HTTP 200' }
    }
    finally {
        [IO.File]::WriteAllText($archivo, $original, $utf8)
        Write-Host '(archivo restaurado)' -ForegroundColor DarkGray
    }
    Probar 'docker compose exec -T proxy nginx -t' 'test is successful' `
        { param($s, $c) $c -eq 0 }

    Titulo 'F2. Backend (L3) detenido: el proxy no puede entregar la solicitud'
    Probar 'docker compose stop backend' 'backend detenido' { param($s, $c) $c -eq 0 }
    Probar 'docker compose exec -T cliente curl -s -o /dev/null -w "HTTP %{http_code}\n" http://proxy:8080/api/health' 'HTTP 504 (o 502): el proxy no conecta con L3' `
        { param($s, $c) $s -match 'HTTP 50[24]' }
    Esperar-Sano 'backend'
    Probar 'docker compose exec -T cliente curl -s -o /dev/null -w "HTTP %{http_code}\n" http://proxy:8080/api/health' 'HTTP 200 al volver el backend' `
        { param($s, $c) $s -match 'HTTP 200' }

    Titulo 'F3. PostgreSQL (L4) detenido: el health lo informa con 503'
    Probar 'docker compose stop postgres' 'postgres detenido' { param($s, $c) $c -eq 0 }
    Probar 'docker compose exec -T cliente curl -s -w "\nHTTP %{http_code}\n" http://proxy:8080/api/health' 'HTTP 503, status degradado, base_datos sin conexión' `
        { param($s, $c) $s -match 'HTTP 503' -and $s -match 'degradado' }
    Esperar-Sano 'postgres'
    Esperar-Sano 'backend'
    Probar 'docker compose exec -T cliente curl -s -w "\nHTTP %{http_code}\n" http://proxy:8080/api/health' 'HTTP 200 al volver la base de datos' `
        { param($s, $c) $s -match 'HTTP 200' }
}

Write-Host ''
if ($script:errores -eq 0) {
    Write-Host 'Todas las comprobaciones dieron el resultado esperado.' -ForegroundColor Green
} else {
    Write-Host "Comprobaciones con resultado distinto al esperado: $($script:errores)" -ForegroundColor Red
}
