<#
  Prueba de extremo a extremo a través de L1 (NGINX): simula al cliente (L2).
  Flujo: estado -> login admin -> categorías -> crear producto -> registrar cliente -> login
         -> ver producto -> crear pedido -> pagar -> ver pedido pagado -> ver stock.
  Cada solicitud lleva X-Request-ID "<Etiqueta>-NN" para buscarla en los registros.
  Uso:  powershell -ExecutionPolicy Bypass -File .\prueba-e2e.ps1 -Etiqueta inicial
  No muestra contraseñas, tokens ni cuerpos: solo método, ruta, código, instancia y tiempo.
#>
param(
    [string]$Etiqueta = 'e2e',
    [string]$Base = 'http://127.0.0.1:8080/api'
)
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [Text.Encoding]::UTF8
Set-Location $PSScriptRoot

# Credenciales del administrador del laboratorio: se leen de .env y no se imprimen.
$cfg = @{}
Get-Content .env | Where-Object { $_ -match '^\s*([A-Z_]+)=(.*)$' } | ForEach-Object { $cfg[$Matches[1]] = $Matches[2] }

$script:n = 0
$script:resultados = @()
$tmp = Join-Path $env:TEMP "e2e-$PID"

function Llamar([string]$Paso, [string]$Metodo, [string]$Ruta, $Cuerpo = $null, [string]$Token = '', [int[]]$Esperado = @(200)) {
    $script:n++
    $rid = '{0}-{1:00}' -f $Etiqueta, $script:n
    $a = @('-s', '--max-time', '10', '-o', "$tmp.out", '-D', '-', '-w', '##%{http_code} %{time_total}',
           '-X', $Metodo, '-H', "X-Request-ID: $rid", '-H', 'Accept: application/json')
    if ($Token) { $a += @('-H', "Authorization: Bearer $Token") }
    if ($null -ne $Cuerpo) {
        [IO.File]::WriteAllText("$tmp.json", ($Cuerpo | ConvertTo-Json -Depth 5 -Compress), (New-Object Text.UTF8Encoding $false))
        $a += @('-H', 'Content-Type: application/json', '--data-binary', "@$tmp.json")
    }
    $hora = Get-Date -Format 'HH:mm:ss.fff'
    $salida = & curl.exe @a "$Base$Ruta"
    $ultima = ($salida | Where-Object { $_ -like '##*' } | Select-Object -Last 1)
    $codigo = 0; $tiempo = 0.0
    if ($ultima -match '##(\d+) ([\d.,]+)') { $codigo = [int]$Matches[1]; $tiempo = [double]::Parse($Matches[2].Replace(',', '.'), [Globalization.CultureInfo]::InvariantCulture) }
    $inst = ($salida | Where-Object { $_ -match '^X-Backend-Instance:\s*(\S+)' } | ForEach-Object { $Matches[1] } | Select-Object -Last 1)
    if (-not $inst) { $inst = '-' }
    $json = $null
    if ((Test-Path "$tmp.out") -and $codigo -ge 200 -and $codigo -lt 300) {
        try { $json = [IO.File]::ReadAllText("$tmp.out", [Text.Encoding]::UTF8) | ConvertFrom-Json } catch { }
    }
    $ok = $Esperado -contains $codigo
    $script:resultados += [pscustomobject]@{ Paso = $Paso; Codigo = $codigo; Instancia = $inst; Tiempo = $tiempo; Ok = $ok }
    Write-Host ('{0}  {1,-14} {2,-30} {3,-6} {4,-32} {5,3}  {6,-9} {7,6:N3} s  {8}' -f `
        $hora, $rid, $Paso, $Metodo, $Ruta, $codigo, $inst, $tiempo, $(if ($ok) { 'OK' } else { 'FALLA' }))
    return $json
}

Write-Output ''
Write-Output "Prueba E2E '$Etiqueta' a través de L1 ($Base)"
Write-Output ('{0,-12}  {1,-14} {2,-30} {3,-6} {4,-32} {5,3}  {6,-9} {7,8}' -f 'hora', 'X-Request-ID', 'paso', 'método', 'ruta', 'HTTP', 'instancia', 'tiempo')

$estado = Llamar 'Estado del backend' 'GET' '/health'
Llamar 'Estado del backend' 'GET' '/health' | Out-Null
$admin = Llamar 'Login administrador' 'POST' '/auth/login' @{ email = $cfg['ADMIN_EMAIL']; password = $cfg['ADMIN_PASSWORD'] } -Esperado 200, 201
$tokenAdmin = if ($admin) { $admin.access_token } else { '' }
$cats = Llamar 'Listar categorías' 'GET' '/catalog/categories'
$catId = if ($cats) { @($cats)[0].id } else { $null }
$prod = Llamar 'Crear producto (admin)' 'POST' '/products' @{ name = "Producto E2E $Etiqueta"; description = 'Producto de la prueba E2E'; price = 25.5; stock = 50; categoryId = $catId } $tokenAdmin -Esperado 201
$prodId = if ($prod) { $prod.id } else { 0 }
$correo = 'cliente.{0}.{1}@lab.test' -f $Etiqueta, (Get-Date -Format 'HHmmssfff')
$clave = 'Cli-' + [guid]::NewGuid().ToString('N').Substring(0, 12)
Llamar 'Registrar cliente' 'POST' '/auth/register' @{ name = 'Cliente E2E'; email = $correo; password = $clave } -Esperado 201 | Out-Null
$cli = Llamar 'Login cliente' 'POST' '/auth/login' @{ email = $correo; password = $clave } -Esperado 200, 201
$tokenCli = if ($cli) { $cli.access_token } else { '' }
Llamar 'Ver producto' 'GET' "/catalog/products/$prodId" | Out-Null
$pedido = Llamar 'Crear pedido (2 unidades)' 'POST' '/orders' @{ items = @(@{ productId = $prodId; quantity = 2 }) } $tokenCli -Esperado 201
$pedidoId = if ($pedido) { $pedido.id } else { 0 }
Llamar 'Pagar pedido' 'POST' '/payments' @{ orderId = $pedidoId; method = 'card' } $tokenCli -Esperado 201 | Out-Null
$mios = Llamar 'Ver mis pedidos' 'GET' '/orders/my' -Token $tokenCli
$final = Llamar 'Ver stock del producto' 'GET' "/catalog/products/$prodId"

Remove-Item "$tmp.out", "$tmp.json" -ErrorAction SilentlyContinue

# Comprobaciones de negocio
$pagado = @($mios) | Where-Object { $_.id -eq $pedidoId } | Select-Object -First 1
$okEstado = $pagado -and $pagado.status -eq 'paid'
$okStock = $final -and [int]$final.stock -eq 48
$okSalud = $estado -and $estado.database -eq 'up' -and $estado.files -eq 'up'
$fallos = @($script:resultados | Where-Object { -not $_.Ok }).Count
$porInst = ($script:resultados | Group-Object Instancia | ForEach-Object { "$($_.Name) $($_.Count)" }) -join ', '
$lentas = @($script:resultados | Where-Object { $_.Tiempo -ge 0.5 }).Count
$max = ($script:resultados | Measure-Object Tiempo -Maximum).Maximum
$total = ($script:resultados | Measure-Object Tiempo -Sum).Sum

Write-Output ''
Write-Output ("Resumen '{0}': {1}/{2} pasos con el código esperado · instancias: {3}" -f $Etiqueta, ($script:resultados.Count - $fallos), $script:resultados.Count, $porInst)
Write-Output ("  L4 y L5 según /health: database={0}, files={1} · pedido {2}: {3} · stock 50 -> {4}" -f `
    $estado.database, $estado.files, $pedidoId, $(if ($pagado) { $pagado.status } else { 'no encontrado' }), $(if ($final) { $final.stock } else { '?' }))
Write-Output ("  Tiempo total {0:N3} s · máximo {1:N3} s · solicitudes de 0,5 s o más: {2}" -f $total, $max, $lentas)
$todoOk = ($fallos -eq 0) -and $okEstado -and $okStock -and $okSalud
Write-Output ("  Resultado: {0}" -f $(if ($todoOk) { 'PRUEBA SUPERADA' } else { 'PRUEBA CON FALLOS' }))
if (-not $todoOk) { exit 1 }
