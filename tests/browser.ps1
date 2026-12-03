param(
    [string]$BaseUrl = 'http://localhost/usted_hostel_mgt',
    [string]$Email = '',
    [string]$Password = ''
)
$ErrorActionPreference = 'Stop'
$chromePath = 'C:\Program Files\Google\Chrome\Application\chrome.exe'
$artifactRoot = Join-Path $PSScriptRoot 'artifacts'
New-Item -ItemType Directory -Path $artifactRoot -Force | Out-Null
$profilePath = Join-Path $artifactRoot ('chrome-' + [guid]::NewGuid().ToString('N'))
$browserProcess = $null
$socket = $null
$script:messageId = 0
function Send-Cdp([string]$method, [hashtable]$params = @{}) {
    $script:messageId++
    $expectedId = $script:messageId
    $json = @{id=$expectedId;method=$method;params=$params} | ConvertTo-Json -Depth 20 -Compress
    $bytes = [Text.Encoding]::UTF8.GetBytes($json)
    $socket.SendAsync([ArraySegment[byte]]::new($bytes), [Net.WebSockets.WebSocketMessageType]::Text, $true, [Threading.CancellationToken]::None).GetAwaiter().GetResult() | Out-Null
    do {
        $stream = [IO.MemoryStream]::new()
        do {
            $buffer = New-Object byte[] 65536
            $response = $socket.ReceiveAsync([ArraySegment[byte]]::new($buffer),[Threading.CancellationToken]::None).GetAwaiter().GetResult()
            $stream.Write($buffer,0,$response.Count)
        } until ($response.EndOfMessage)
        $message = [Text.Encoding]::UTF8.GetString($stream.ToArray()) | ConvertFrom-Json
        $stream.Dispose()
    } until ($message.id -eq $expectedId)
    if ($message.error) { throw ($message.error | ConvertTo-Json -Compress) }
    return $message.result
}
function Evaluate([string]$expression) {
    $result = Send-Cdp 'Runtime.evaluate' @{expression=$expression;returnByValue=$true;awaitPromise=$true}
    if ($result.exceptionDetails) { throw ($result.exceptionDetails | ConvertTo-Json -Depth 8) }
    return $result.result.value
}
function Wait-Page {
    for ($i=0;$i -lt 60;$i++) {
        Start-Sleep -Milliseconds 100
        if ((Evaluate 'document.readyState') -eq 'complete') { return }
    }
    throw 'Page did not finish loading.'
}
try {
    $browserProcess = Start-Process -FilePath $chromePath -ArgumentList @('--headless=new','--disable-gpu','--no-first-run','--no-default-browser-check','--remote-debugging-port=19227',('--user-data-dir="' + $profilePath + '"'),'about:blank') -PassThru -WindowStyle Hidden
    for ($i=0;$i -lt 60;$i++) {
        try { $targets=Invoke-RestMethod 'http://127.0.0.1:19227/json'; break } catch { Start-Sleep -Milliseconds 100 }
    }
    $target=$targets | Where-Object type -eq 'page' | Select-Object -First 1
    if (!$target) { throw 'No browser target available.' }
    $socket=[Net.WebSockets.ClientWebSocket]::new()
    $socket.ConnectAsync([uri]$target.webSocketDebuggerUrl,[Threading.CancellationToken]::None).GetAwaiter().GetResult() | Out-Null
    Send-Cdp 'Page.enable' | Out-Null
    Send-Cdp 'Page.navigate' @{url="$BaseUrl/login.php"} | Out-Null
    Wait-Page
    if ($Email -and $Password) {
        $emailJson=ConvertTo-Json -InputObject $Email -Compress
        $passwordJson=ConvertTo-Json -InputObject $Password -Compress
        Evaluate "document.querySelector('#email').value=$emailJson;document.querySelector('#password').value=$passwordJson;document.querySelector('button[type=submit]').click();true" | Out-Null
        Start-Sleep -Milliseconds 400
        Wait-Page
        if ((Evaluate 'location.pathname').EndsWith('login.php')) { throw 'Browser sign-in failed.' }
        $pages=@('dashboard.php','rooms.php','bookings.php','payments.php','refunds.php','profile.php')
        if ((Evaluate 'document.body.textContent.includes("ADMINISTRATOR")')) { $pages += @('manage.php','users.php') }
    } else { $pages=@('login.php','register.php') }
    $checks=0
    foreach ($width in @(320,390,768,1366)) {
        Send-Cdp 'Emulation.setDeviceMetricsOverride' @{width=$width;height=900;deviceScaleFactor=1;mobile=($width -lt 768)} | Out-Null
        foreach ($page in $pages) {
            Send-Cdp 'Page.navigate' @{url="$BaseUrl/$page"} | Out-Null
            Wait-Page
            $audit=Evaluate 'JSON.stringify({width:innerWidth,scroll:document.documentElement.scrollWidth,duplicates:[...document.querySelectorAll("[id]")].map(e=>e.id).filter((id,i,ids)=>ids.indexOf(id)!==i),invalidLabels:[...document.querySelectorAll("label[for]")].filter(e=>!document.getElementById(e.htmlFor)).length,error:document.body.textContent.includes("Fatal error")||document.body.textContent.includes("Service unavailable")})'
            $result=$audit | ConvertFrom-Json
            if ($result.scroll -gt $result.width -or $result.duplicates.Count -gt 0 -or $result.invalidLabels -gt 0 -or $result.error) { throw "Layout/page audit failed: $page at $width : $audit" }
            if ($width -eq 390 -or $width -eq 1366) {
                $screenshot=Send-Cdp 'Page.captureScreenshot' @{format='png';captureBeyondViewport=$true}
                [IO.File]::WriteAllBytes((Join-Path $artifactRoot ($page.Replace('.php','')+'-'+$width+'.png')),[Convert]::FromBase64String($screenshot.data))
            }
            $checks++
            Write-Output "PASS: $page at ${width}px"
        }
    }
    Write-Output "$checks browser layout checks passed. Screenshots: $artifactRoot"
} finally {
    if ($socket) { $socket.Dispose() }
    if ($browserProcess -and !$browserProcess.HasExited) { Stop-Process -Id $browserProcess.Id }
    Start-Sleep -Milliseconds 500
    if (Test-Path -LiteralPath $profilePath) {
        $resolvedProfile = (Resolve-Path -LiteralPath $profilePath).Path
        $resolvedArtifacts = (Resolve-Path -LiteralPath $artifactRoot).Path.TrimEnd('\') + '\'
        if ($resolvedProfile.StartsWith($resolvedArtifacts, [StringComparison]::OrdinalIgnoreCase) -and (Split-Path $resolvedProfile -Leaf) -match '^chrome-[a-f0-9]{32}$') {
            try { Remove-Item -LiteralPath $resolvedProfile -Recurse -Force } catch { Write-Warning 'Close the test browser before removing its temporary profile from tests/artifacts.' }
        }
    }
}
