<#
.SYNOPSIS
    Qarz Pro — запуск установленной программы (ярлык «Qarz Pro»).

.DESCRIPTION
    Делает всё, что раньше нужно было делать руками (XAMPP, setup_and_run.bat, окна консоли):

      1. При ПЕРВОМ запуске создаёт свою базу данных (встроенный MariaDB лежит в runtime\mariadb,
         ничего устанавливать в систему не нужно) со случайным паролем.
      2. Запускает базу (только для этого компьютера, 127.0.0.1) и веб-сервер PHP — оба скрыто.
      3. Прогоняет scripts\setup.php: создаёт/обновляет структуру базы и config.php. Поэтому после
         обновления программы все миграции накатываются сами.
      4. Открывает программу в ОТДЕЛЬНОМ окне без адресной строки (режим приложения Edge/Chrome —
         выглядит и ведёт себя как обычная программа).
      5. Когда окно закрыто: делает копию базы в data\backups (по одной на день, хранится 30),
         аккуратно останавливает базу и сервер.

    Если программа уже запущена — просто открывает ещё одно окно.

    Параметры:
      -Stop    остановить сервер и базу (ярлык «Остановить Qarz Pro»)
      -Check   проверить компьютер и записать отчёт в data\logs\check.txt (ярлык «Проверка Qarz Pro»)

    Где что лежит (папка установки, по умолчанию C:\QarzPro):
      qarz-pro\   сама программа (код, config\config.php, storage\uploads — фото клиентов, public\uploads — фото товаров)
      runtime\    PHP и MariaDB
      data\       ВАШИ ДАННЫЕ: mysql (база), backups (копии), logs, db.secret (пароль базы)

    Все ошибки пишутся в data\logs\launcher.log; при сбое показывается окно с причиной.
    Файл рассчитан на Windows PowerShell 5.1 (есть в любой Windows 10/11) — без возможностей PowerShell 7.
#>
param(
    [switch]$Stop,
    [switch]$Check
)

$ErrorActionPreference = 'Stop'
try { [Console]::OutputEncoding = [System.Text.Encoding]::UTF8 } catch { }
try {
    Add-Type -AssemblyName System.Windows.Forms
    Add-Type -AssemblyName System.Drawing
} catch { }

# ============================ пути ============================
$Root       = Split-Path -Parent $PSScriptRoot            # например C:\QarzPro
$Project    = Join-Path $Root 'qarz-pro'
$PhpDir     = Join-Path $Root 'runtime\php'
$DbDir      = Join-Path $Root 'runtime\mariadb'
$DataDir    = Join-Path $Root 'data'
$MysqlData  = Join-Path $DataDir 'mysql'
$LogDir     = Join-Path $DataDir 'logs'
$RunDir     = Join-Path $DataDir 'run'
$SessDir    = Join-Path $DataDir 'sessions'
$BackupDir  = Join-Path $DataDir 'backups'
$BrowserDir = Join-Path $DataDir 'browser'
$SecretFile = Join-Path $DataDir 'db.secret'
$InitMarker = Join-Path $DataDir 'mysql.initialized'
$StateFile  = Join-Path $RunDir 'state.json'
$LogFile    = Join-Path $LogDir 'launcher.log'
$PhpIni     = Join-Path $PhpDir 'php.ini'
$MyIni      = Join-Path $DataDir 'my.ini'
$SetupPhp   = Join-Path $Project 'scripts\setup.php'
$DbName     = 'qarz_db'

$Php        = Join-Path $PhpDir 'php.exe'
$DbBin      = Join-Path $DbDir 'bin'

function Find-Bin([string[]]$Names) {
    foreach ($n in $Names) {
        $p = Join-Path $DbBin $n
        if (Test-Path -LiteralPath $p) { return $p }
    }
    return $null
}
# В разных версиях MariaDB программы называются по-разному (mysqld.exe / mariadbd.exe и т. д.).
$Mysqld    = Find-Bin @('mariadbd.exe', 'mysqld.exe')
$InstallDb = Find-Bin @('mariadb-install-db.exe', 'mysql_install_db.exe')
$DbAdmin   = Find-Bin @('mariadb-admin.exe', 'mysqladmin.exe')
$DbClient  = Find-Bin @('mariadb.exe', 'mysql.exe')
$DbDump    = Find-Bin @('mariadb-dump.exe', 'mysqldump.exe')

$script:Splash      = $null
$script:SplashLabel = $null
$script:Mutex       = $null

# ======================= вспомогательные =======================
function Write-Log([string]$Message) {
    try {
        if (-not (Test-Path -LiteralPath $LogDir)) { New-Item -ItemType Directory -Force -Path $LogDir | Out-Null }
        $line = '{0:yyyy-MM-dd HH:mm:ss}  {1}' -f (Get-Date), $Message
        Add-Content -LiteralPath $LogFile -Value $line -Encoding UTF8
    } catch { }
}

function Show-Message([string]$Text, [string]$Icon) {
    try {
        [void][System.Windows.Forms.MessageBox]::Show($Text, 'Qarz Pro', 'OK', $Icon)
    } catch { }
}

function Show-Error([string]$Text) {
    Write-Log ('ОШИБКА: ' + $Text)
    Show-Message ($Text + "`r`n`r`nПодробности записаны в файл:`r`n" + $LogFile) 'Error'
}

function Write-TextFile([string]$Path, [string]$Text) {
    # UTF-8 БЕЗ метки BOM: с BOM php.ini и my.ini читаются неверно.
    $enc = New-Object System.Text.UTF8Encoding($false)
    [System.IO.File]::WriteAllText($Path, $Text, $enc)
}

function Pump {
    try { [System.Windows.Forms.Application]::DoEvents() } catch { }
}

function Show-Splash([string]$Text) {
    try {
        $f = New-Object System.Windows.Forms.Form
        $f.Text = 'Qarz Pro'
        $f.FormBorderStyle = 'FixedDialog'
        $f.StartPosition = 'CenterScreen'
        $f.ControlBox = $false
        $f.TopMost = $true
        $f.ClientSize = New-Object System.Drawing.Size(400, 112)
        $icon = Join-Path $PSScriptRoot 'app_icon.ico'
        if (Test-Path -LiteralPath $icon) { $f.Icon = New-Object System.Drawing.Icon($icon) }

        $l = New-Object System.Windows.Forms.Label
        $l.AutoSize = $false
        $l.Location = New-Object System.Drawing.Point(20, 18)
        $l.Size = New-Object System.Drawing.Size(360, 40)
        $l.Text = $Text

        $p = New-Object System.Windows.Forms.ProgressBar
        $p.Style = 'Marquee'
        $p.MarqueeAnimationSpeed = 30
        $p.Location = New-Object System.Drawing.Point(20, 70)
        $p.Size = New-Object System.Drawing.Size(360, 18)

        $f.Controls.Add($l)
        $f.Controls.Add($p)
        $f.Show()
        Pump
        $script:Splash = $f
        $script:SplashLabel = $l
    } catch {
        $script:Splash = $null
    }
}

function Set-Splash([string]$Text) {
    Write-Log $Text
    if ($script:Splash) {
        try { $script:SplashLabel.Text = $Text } catch { }
        Pump
    }
}

function Close-Splash {
    if ($script:Splash) {
        try { $script:Splash.Close(); $script:Splash.Dispose() } catch { }
        $script:Splash = $null
    }
}

# ----------------------- порты и процессы -----------------------
function Test-PortFree([int]$Port) {
    $listener = $null
    try {
        $listener = New-Object System.Net.Sockets.TcpListener([System.Net.IPAddress]::Loopback, $Port)
        $listener.Start()
        return $true
    } catch {
        return $false
    } finally {
        if ($listener) { try { $listener.Stop() } catch { } }
    }
}

function Test-PortOpen([int]$Port) {
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $async = $client.BeginConnect('127.0.0.1', $Port, $null, $null)
        if ($async.AsyncWaitHandle.WaitOne(400) -and $client.Connected) { return $true }
        return $false
    } catch {
        return $false
    } finally {
        $client.Close()
    }
}

function Get-FreePort([int]$From) {
    for ($p = $From; $p -lt ($From + 60); $p++) {
        if (Test-PortFree $p) { return $p }
    }
    throw ('Не нашёл свободный порт, начиная с ' + $From + '. Закройте лишние программы и повторите.')
}

function Wait-Port([int]$Port, [int]$Seconds, $Proc) {
    $deadline = (Get-Date).AddSeconds($Seconds)
    while ((Get-Date) -lt $deadline) {
        if (Test-PortOpen $Port) { return $true }
        if ($Proc -and $Proc.HasExited) { return $false }
        Pump
        Start-Sleep -Milliseconds 300
    }
    return $false
}

function Test-ProcAlive($ProcId, [string[]]$Names) {
    if (-not $ProcId) { return $false }
    $p = Get-Process -Id ([int]$ProcId) -ErrorAction SilentlyContinue
    if (-not $p) { return $false }
    foreach ($n in $Names) {
        if ($p.ProcessName -like ('*' + $n + '*')) { return $true }
    }
    return $false
}

# Запускает программу скрыто, ждёт окончания (окно «запускается» при этом не зависает),
# складывает вывод в data\logs\<Tag>.out.log / .err.log и возвращает код выхода.
function Invoke-Hidden([string]$Exe, [string[]]$ArgList, [string]$Tag) {
    $outFile = Join-Path $LogDir ($Tag + '.out.log')
    $errFile = Join-Path $LogDir ($Tag + '.err.log')
    $p = Start-Process -FilePath $Exe -ArgumentList $ArgList -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput $outFile -RedirectStandardError $errFile
    $null = $p.Handle      # без этого у Start-Process -PassThru бывает пустой ExitCode
    while (-not $p.HasExited) {
        Pump
        Start-Sleep -Milliseconds 120
    }
    $p.WaitForExit()
    foreach ($f in @($outFile, $errFile)) {
        if ((Test-Path -LiteralPath $f) -and ((Get-Item -LiteralPath $f).Length -gt 0)) {
            Write-Log ('[' + $Tag + '] ' + (Get-Content -LiteralPath $f -Raw -Encoding UTF8))
        }
    }
    return $p.ExitCode
}

# ----------------------- состояние запущенного -----------------------
function Read-State {
    if (Test-Path -LiteralPath $StateFile) {
        try { return (Get-Content -LiteralPath $StateFile -Raw | ConvertFrom-Json) } catch { }
    }
    return $null
}

function Write-State([hashtable]$Data) {
    if (-not (Test-Path -LiteralPath $RunDir)) { New-Item -ItemType Directory -Force -Path $RunDir | Out-Null }
    Write-TextFile $StateFile ($Data | ConvertTo-Json)
}

function Clear-State {
    Remove-Item -LiteralPath $StateFile -Force -ErrorAction SilentlyContinue
}

# ----------------------- конфигурация PHP и MariaDB -----------------------
function Write-PhpIni {
    $ext   = ($PhpDir -replace '\\', '/') + '/ext'
    $errLg = ($LogDir -replace '\\', '/') + '/php-error.log'
    $sess  = ($SessDir -replace '\\', '/')
    $lines = @(
        '; Создаётся автоматически при каждом запуске Qarz Pro - руками не править.',
        ('extension_dir = "{0}"' -f $ext),
        'extension=curl',
        'extension=fileinfo',
        'extension=gd',
        'extension=mbstring',
        'extension=openssl',
        'extension=pdo_mysql',
        'date.timezone = Asia/Tashkent',
        'default_charset = UTF-8',
        'memory_limit = 256M',
        'upload_max_filesize = 12M',
        'post_max_size = 16M',
        'max_execution_time = 60',
        'display_errors = Off',
        'log_errors = On',
        ('error_log = "{0}"' -f $errLg),
        ('session.save_path = "{0}"' -f $sess)
    )
    # Список корневых сертификатов для HTTPS (Telegram). Кладётся в сборку как runtime\php\cacert.pem.
    $ca = Join-Path $PhpDir 'cacert.pem'
    if (Test-Path -LiteralPath $ca) {
        $caFwd = $ca -replace '\\', '/'
        $lines += ('curl.cainfo = "{0}"' -f $caFwd)
        $lines += ('openssl.cafile = "{0}"' -f $caFwd)
    }
    Write-TextFile $PhpIni ($lines -join "`r`n")
}

function Write-MyIni([int]$Port) {
    $base = $DbDir -replace '\\', '/'
    $data = $MysqlData -replace '\\', '/'
    $eLog = ($LogDir -replace '\\', '/') + '/mariadb-error.log'
    $lines = @(
        '[mysqld]',
        ('basedir={0}' -f $base),
        ('datadir={0}' -f $data),
        ('port={0}' -f $Port),
        'bind-address=127.0.0.1',
        'character-set-server=utf8mb4',
        'collation-server=utf8mb4_general_ci',
        "default-time-zone='+05:00'",
        'innodb_buffer_pool_size=128M',
        'max_connections=40',
        ('log_error={0}' -f $eLog),
        '',
        '[client]',
        'default-character-set=utf8mb4'
    )
    Write-TextFile $MyIni ($lines -join "`r`n")
}

function New-Secret {
    # Только латиница и цифры — не нужно ничего экранировать ни в командной строке, ни в config.php.
    $chars = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'
    $bytes = New-Object byte[] 24
    $rng = New-Object System.Security.Cryptography.RNGCryptoServiceProvider
    $rng.GetBytes($bytes)
    $sb = New-Object System.Text.StringBuilder
    foreach ($b in $bytes) { [void]$sb.Append($chars[$b % $chars.Length]) }
    return $sb.ToString()
}

function Initialize-Database([int]$Port) {
    if (Test-Path -LiteralPath $InitMarker) { return }

    # Метки нет — значит, база ещё ни разу не создавалась до конца (данных пользователя там быть не может),
    # поэтому недоделанные остатки прошлой попытки можно безопасно убрать.
    if (Test-Path -LiteralPath $MysqlData) { Remove-Item -LiteralPath $MysqlData -Recurse -Force -ErrorAction SilentlyContinue }
    New-Item -ItemType Directory -Force -Path $MysqlData | Out-Null

    Set-Splash 'Первый запуск: создаю базу данных (до минуты)...'
    $secret = New-Secret
    $argList = @(
        ('--datadir="{0}"' -f $MysqlData),
        ('--password={0}' -f $secret),
        ('--port={0}' -f $Port)
    )
    $code = Invoke-Hidden $InstallDb $argList 'install-db'
    if ($code -ne 0) {
        throw ('Не удалось создать базу данных (код ' + $code + ').')
    }
    Write-TextFile $SecretFile $secret
    Write-TextFile $InitMarker ('{0:yyyy-MM-dd HH:mm:ss}' -f (Get-Date))
}

function Backup-Database([int]$Port, [string]$Secret) {
    if (-not $DbDump) { return }
    try {
        New-Item -ItemType Directory -Force -Path $BackupDir | Out-Null
        $file = Join-Path $BackupDir ('qarz_{0:yyyy-MM-dd}.sql' -f (Get-Date))
        $tmp  = $file + '.tmp'
        $env:MYSQL_PWD = $Secret
        $argList = @('--protocol=tcp', '-h', '127.0.0.1', '-P', "$Port", '-u', 'root',
                     '--single-transaction', '--routines', '--default-character-set=utf8mb4',
                     ('--result-file="{0}"' -f $tmp), $DbName)
        $code = Invoke-Hidden $DbDump $argList 'dump'
        Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue
        if ($code -eq 0 -and (Test-Path -LiteralPath $tmp)) {
            Move-Item -LiteralPath $tmp -Destination $file -Force
            Write-Log ('Копия базы: ' + $file)
            # Храним 30 последних копий.
            Get-ChildItem -LiteralPath $BackupDir -Filter 'qarz_*.sql' |
                Sort-Object Name -Descending | Select-Object -Skip 30 |
                Remove-Item -Force -ErrorAction SilentlyContinue
        } else {
            Remove-Item -LiteralPath $tmp -Force -ErrorAction SilentlyContinue
            Write-Log ('Копия базы не создана (код ' + $code + ') - прежняя копия за этот день не тронута.')
        }
    } catch {
        Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue
        Write-Log ('Копия базы: ошибка - ' + $_.Exception.Message)
    }
}

# Останавливает всё, что запущено лаунчером: копия базы -> PHP -> база (аккуратно, со сбросом на диск).
function Stop-All {
    $st = Read-State
    if (-not $st) { return }
    Write-Log 'Останавливаю программу'

    $secret = $null
    if (Test-Path -LiteralPath $SecretFile) { $secret = (Get-Content -LiteralPath $SecretFile -Raw).Trim() }
    $dbPort = 0
    if ($st.dbPort) { $dbPort = [int]$st.dbPort }
    $dbAlive = ($st.dbPid -and (Test-ProcAlive $st.dbPid @('mysqld', 'mariadbd')))

    if ($dbAlive -and $secret -and $dbPort -gt 0) {
        Backup-Database $dbPort $secret
    }

    if ($st.phpPid -and (Test-ProcAlive $st.phpPid @('php'))) {
        Stop-Process -Id ([int]$st.phpPid) -Force -ErrorAction SilentlyContinue
    }
    if ($st.botPid -and (Test-ProcAlive $st.botPid @('php'))) {
        Stop-Process -Id ([int]$st.botPid) -Force -ErrorAction SilentlyContinue
    }

    if ($dbAlive) {
        if ($DbAdmin -and $secret -and $dbPort -gt 0) {
            $env:MYSQL_PWD = $secret
            [void](Invoke-Hidden $DbAdmin @('--protocol=tcp', '-h', '127.0.0.1', '-P', "$dbPort", '-u', 'root', 'shutdown') 'shutdown')
            Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue
        }
        $p = Get-Process -Id ([int]$st.dbPid) -ErrorAction SilentlyContinue
        if ($p) {
            if (-not $p.WaitForExit(30000)) {
                Write-Log 'База не остановилась за 30 секунд - завершаю принудительно'
                Stop-Process -Id $p.Id -Force -ErrorAction SilentlyContinue
            }
        }
    }
    Clear-State
}

# ----------------------- браузер -----------------------
function Find-Browser {
    $bases = @(${env:ProgramFiles(x86)}, $env:ProgramFiles, $env:LOCALAPPDATA) | Where-Object { $_ }
    $rels  = @('Microsoft\Edge\Application\msedge.exe', 'Google\Chrome\Application\chrome.exe')
    foreach ($rel in $rels) {
        foreach ($b in $bases) {
            $p = Join-Path $b $rel
            if (Test-Path -LiteralPath $p) { return $p }
        }
    }
    return $null
}

# Сколько процессов браузера сейчас работает с нашей папкой профиля (data\browser). Считаем по командной
# строке, а не по хендлу запущенного процесса: Edge/Chrome иногда передают запуск другому процессу, и
# запущенный нами завершается сразу, хотя окно открыто.
function Get-ProfileProcessCount {
    try {
        $needle = '*' + $BrowserDir + '*'
        $all = @(Get-CimInstance Win32_Process -Filter "Name='msedge.exe' OR Name='chrome.exe'" -ErrorAction Stop)
        $mine = @($all | Where-Object { $_.CommandLine -and ($_.CommandLine -like $needle) })
        return $mine.Count
    } catch {
        return 0
    }
}

# Открывает программу в окне без адресной строки. Возвращает $true, если окно было в режиме приложения
# (и $Wait = $true — функция вернётся только когда окно закрыто), $false — если открылся обычный браузер.
function Open-App([string]$Url, [bool]$Wait) {
    $browser = Find-Browser
    if ($browser) {
        # Отдельная папка профиля нужна, чтобы это был свой процесс браузера: по его завершению мы
        # понимаем, что окно закрыто. Заодно в нём сохраняется разрешение на камеру (сканер штрихкодов).
        $browserArgs = @(
            ('--app=' + $Url),
            ('--user-data-dir="{0}"' -f $BrowserDir),
            '--no-first-run',
            '--no-default-browser-check',
            '--disable-background-mode',
            '--window-size=1366,840'
        )
        Start-Process -FilePath $browser -ArgumentList $browserArgs | Out-Null
        if ($Wait) {
            # Даём браузеру время появиться в списке процессов, затем ждём, пока их не останется.
            Start-Sleep -Seconds 4
            $gone = 0
            while ($gone -lt 3) {
                if ((Get-ProfileProcessCount) -eq 0) { $gone++ } else { $gone = 0 }
                Start-Sleep -Seconds 1
            }
        }
        return $true
    }
    Start-Process $Url | Out-Null
    return $false
}

# ======================== режим -Check ========================
function Invoke-Check {
    foreach ($d in @($DataDir, $LogDir, $SessDir)) {
        if (-not (Test-Path -LiteralPath $d)) { New-Item -ItemType Directory -Force -Path $d | Out-Null }
    }
    $rows = New-Object System.Collections.Generic.List[string]
    # Счётчик — в хеш-таблице: вложенная функция меняет её содержимое, а обычную переменную
    # родителя изменить не смогла бы (она бы создала свою копию).
    $stat = @{ Bad = 0 }

    function Add-Row([bool]$Ok, [string]$Text) {
        if ($Ok) {
            $rows.Add('[ OK ] ' + $Text)
        } else {
            $rows.Add('[ !! ] ' + $Text)
            $stat.Bad = $stat.Bad + 1
        }
    }

    $rows.Add('Qarz Pro - проверка компьютера, ' + (Get-Date -Format 'yyyy-MM-dd HH:mm'))
    $rows.Add('Windows: ' + [Environment]::OSVersion.VersionString + ', PowerShell ' + $PSVersionTable.PSVersion)
    $rows.Add('Папка установки: ' + $Root)
    $rows.Add('')

    $badPath = $false
    foreach ($ch in $Root.ToCharArray()) { if ($ch -eq ' ' -or [int]$ch -gt 127) { $badPath = $true } }
    Add-Row (-not $badPath) 'В пути установки нет пробелов и кириллицы (иначе PHP/MariaDB могут не запуститься)'

    Add-Row (Test-Path -LiteralPath (Join-Path $Project 'public\index.php')) 'Файлы программы (qarz-pro\public\index.php)'
    Add-Row (Test-Path -LiteralPath $Php) 'PHP (runtime\php\php.exe)'
    Add-Row ([bool]$Mysqld) 'Сервер базы данных (mariadbd.exe / mysqld.exe)'
    Add-Row ([bool]$InstallDb) 'Создание базы (mariadb-install-db.exe)'
    Add-Row ([bool]$DbClient) 'Клиент базы (mariadb.exe / mysql.exe)'
    Add-Row ([bool]$DbDump) 'Копии базы (mariadb-dump.exe / mysqldump.exe)'

    $vcOk = $false
    try {
        $vc = Get-ItemProperty -Path 'HKLM:\SOFTWARE\Microsoft\VisualStudio\14.0\VC\Runtimes\x64' -ErrorAction Stop
        $vcOk = ($vc.Installed -eq 1)
    } catch { }
    Add-Row $vcOk 'Microsoft Visual C++ 2015-2022 Redistributable (x64) - нужен PHP и MariaDB'

    if (Test-Path -LiteralPath $Php) {
        Write-PhpIni
        try {
            $mods = & $Php -c $PhpIni -m 2>&1
            foreach ($m in @('curl', 'fileinfo', 'gd', 'mbstring', 'openssl', 'pdo_mysql')) {
                Add-Row ($mods -contains $m) ('Расширение PHP: ' + $m)
            }
        } catch {
            Add-Row $false ('PHP не запускается: ' + $_.Exception.Message)
        }
    }

    Add-Row ([bool](Find-Browser)) 'Браузер Microsoft Edge или Google Chrome (для окна программы)'
    Add-Row (Test-Path -LiteralPath (Join-Path $PhpDir 'cacert.pem')) 'Сертификаты для HTTPS (runtime\php\cacert.pem) - для Telegram; без файла берётся хранилище Windows'

    $st = Read-State
    if ($st) {
        $rows.Add('')
        $rows.Add('Сейчас запущено: PHP pid ' + $st.phpPid + ' порт ' + $st.appPort + ', база pid ' + $st.dbPid + ' порт ' + $st.dbPort)
    } else {
        $rows.Add('')
        Add-Row (Test-PortFree 8000) 'Порт 8000 свободен (если занят - программа возьмёт следующий)'
        Add-Row (Test-PortFree 3307) 'Порт 3307 свободен (если занят - программа возьмёт следующий)'
    }

    try {
        $probe = Join-Path $DataDir 'write-test.tmp'
        Write-TextFile $probe 'ok'
        Remove-Item -LiteralPath $probe -Force
        Add-Row $true 'В папку data можно писать'
    } catch {
        Add-Row $false 'В папку data нельзя писать'
    }

    try {
        $drive = New-Object System.IO.DriveInfo($Root.Substring(0, 1))
        $freeGb = [math]::Round($drive.AvailableFreeSpace / 1GB, 1)
        Add-Row ($freeGb -ge 2) ('Свободно места на диске ' + $Root.Substring(0, 1) + ': ' + $freeGb + ' ГБ (нужно хотя бы 2)')
    } catch { }

    $rows.Add('')
    if ($stat.Bad -eq 0) {
        $rows.Add('ИТОГ: всё в порядке.')
    } else {
        $rows.Add('ИТОГ: проблем: ' + $stat.Bad + ' - строки с [ !! ] выше. Покажите этот файл тому, кто вам помогает.')
    }

    $report = Join-Path $LogDir 'check.txt'
    Write-TextFile $report ($rows -join "`r`n")
    Start-Process notepad.exe -ArgumentList ('"{0}"' -f $report)
}

# ======================== режим -Stop ========================
function Invoke-Stop {
    $st = Read-State
    if (-not $st) {
        Show-Message 'Qarz Pro сейчас не запущен.' 'Information'
        return
    }
    Stop-All
    Show-Message 'Qarz Pro остановлен. Копия базы сохранена в папке data\backups.' 'Information'
}

# ======================== обычный запуск ========================
function Start-Main {
    $owns = $false
    try {
        foreach ($d in @($DataDir, $LogDir, $RunDir, $SessDir)) {
            if (-not (Test-Path -LiteralPath $d)) { New-Item -ItemType Directory -Force -Path $d | Out-Null }
        }

        # --- уже запущено? тогда просто открываем ещё одно окно ---
        $st = Read-State
        if ($st -and (Test-ProcAlive $st.phpPid @('php')) -and $st.appPort -and (Test-PortOpen ([int]$st.appPort))) {
            Write-Log 'Программа уже запущена - открываю ещё одно окно'
            [void](Open-App ('http://127.0.0.1:{0}/' -f $st.appPort) $false)
            return 0
        }

        # Имя мьютекса знает установщик (AppMutex) — он не даст обновить программу, пока она открыта.
        # Заодно мьютекс защищает от «нетерпеливого второго клика»: первый запуск идёт около минуты, человек
        # кликает по значку снова — второй экземпляр не должен запускать вторую базу на те же файлы.
        $created = $false
        $script:Mutex = New-Object System.Threading.Mutex($false, 'QarzProRunning', [ref]$created)
        if (-not $created) {
            Write-Log 'Запуск уже идёт в другом экземпляре - жду, пока он закончится'
            Show-Splash ('Qarz Pro уже запускается, подождите...' + "`r`n" + 'Qarz Pro ishga tushmoqda, kuting...')
            $deadline = (Get-Date).AddSeconds(180)
            while ((Get-Date) -lt $deadline) {
                $st2 = Read-State
                if ($st2 -and $st2.appPort -and (Test-PortOpen ([int]$st2.appPort))) {
                    Close-Splash
                    [void](Open-App ('http://127.0.0.1:{0}/' -f $st2.appPort) $false)
                    return 0
                }
                Pump
                Start-Sleep -Milliseconds 500
            }
            throw 'Программа так и не запустилась. Нажмите в меню Пуск «Остановить Qarz Pro» и запустите снова.'
        }

        foreach ($need in @($Php, $Mysqld, $InstallDb, $DbClient)) {
            if (-not $need -or -not (Test-Path -LiteralPath $need)) {
                throw 'Не найдены файлы программы (PHP или база данных). Переустановите Qarz Pro.'
            }
        }

        Show-Splash ('Qarz Pro запускается...' + "`r`n" + 'Qarz Pro ishga tushmoqda...')
        $owns = $true
        Write-PhpIni

        # --- база данных ---
        $dbPort = 0
        $dbPid = 0
        $dbReuse = ($st -and $st.dbPid -and $st.dbPort -and (Test-ProcAlive $st.dbPid @('mysqld', 'mariadbd')) -and (Test-PortOpen ([int]$st.dbPort)))
        if ($dbReuse) {
            $dbPort = [int]$st.dbPort
            $dbPid = [int]$st.dbPid
            Write-Log ('База уже запущена, порт ' + $dbPort)
        } else {
            $dbPort = Get-FreePort 3307
            Initialize-Database $dbPort
            Write-MyIni $dbPort
            Set-Splash 'Запускаю базу данных...'
            $dbProc = Start-Process -FilePath $Mysqld -ArgumentList @(('--defaults-file="{0}"' -f $MyIni)) -WindowStyle Hidden -PassThru
            $null = $dbProc.Handle
            $dbPid = $dbProc.Id
            Write-State @{ dbPid = $dbPid; dbPort = $dbPort; phpPid = 0; appPort = 0 }
            if (-not (Wait-Port $dbPort 90 $dbProc)) {
                throw ('База данных не запустилась. Причина обычно в файле ' + (Join-Path $LogDir 'mariadb-error.log'))
            }
        }
        $secret = (Get-Content -LiteralPath $SecretFile -Raw).Trim()

        # --- структура базы и config.php (повторный запуск безопасен; после обновления накатывает миграции) ---
        Set-Splash 'Проверяю базу данных...'
        $env:QARZ_PROJECT_DIR = $Project
        $env:QARZ_MYSQL_BIN   = $DbClient
        $env:QARZ_DB_HOST     = '127.0.0.1'
        $env:QARZ_DB_PORT     = "$dbPort"
        $env:QARZ_DB_NAME     = $DbName
        $env:QARZ_DB_USER     = 'root'
        $env:QARZ_DB_PASSWORD = $secret
        $code = Invoke-Hidden $Php @('-c', ('"{0}"' -f $PhpIni), ('"{0}"' -f $SetupPhp)) 'setup'
        Remove-Item Env:\QARZ_DB_PASSWORD -ErrorAction SilentlyContinue
        if ($code -ne 0) {
            throw 'Не удалось подготовить базу данных. Подробности - в файлах data\logs\setup.out.log и launcher.log.'
        }

        # --- веб-сервер ---
        $appPort = Get-FreePort 8000
        Set-Splash 'Запускаю программу...'
        # scripts\router.php: без него php -S отдаёт 404 на адреса с точкой (экспорт CSV, скачивание копии .sql).
        $phpArgs = @('-c', ('"{0}"' -f $PhpIni), '-S', ('127.0.0.1:{0}' -f $appPort), '-t', ('"{0}"' -f (Join-Path $Project 'public')), ('"{0}"' -f (Join-Path $Project 'scripts\router.php')))
        $phpProc = Start-Process -FilePath $Php -ArgumentList $phpArgs -WorkingDirectory $Project `
            -WindowStyle Hidden -PassThru -RedirectStandardError (Join-Path $LogDir 'php-server.log')
        $null = $phpProc.Handle
        Write-State @{ dbPid = $dbPid; dbPort = $dbPort; phpPid = $phpProc.Id; appPort = $appPort }
        if (-not (Wait-Port $appPort 30 $phpProc)) {
            throw 'Веб-сервер не запустился. Запустите ярлык «Проверка Qarz Pro» - он покажет, чего не хватает.'
        }

        # --- фоновый процесс Telegram-ботов (этап 4.3): отвечает клиентам и сотрудникам, пока программа открыта ---
        # Остался от прошлого запуска (сбой лаунчера) — останавливаем; второй экземпляр всё равно сам выходит (замок).
        if ($st -and $st.botPid -and (Test-ProcAlive $st.botPid @('php'))) {
            Stop-Process -Id ([int]$st.botPid) -Force -ErrorAction SilentlyContinue
        }
        $botPid = 0
        try {
            $botArgs = @('-c', ('"{0}"' -f $PhpIni), ('"{0}"' -f (Join-Path $Project 'scripts\bot_worker.php')))
            $botProc = Start-Process -FilePath $Php -ArgumentList $botArgs -WorkingDirectory $Project `
                -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $LogDir 'bot-worker.log') `
                -RedirectStandardError (Join-Path $LogDir 'bot-worker.err.log')
            $botPid = $botProc.Id
        } catch {
            # Без бота программа работает: ботов опросит открытие главной страницы.
            Write-Log ('Фоновый процесс бота не запустился: ' + $_.Exception.Message)
        }
        Write-State @{ dbPid = $dbPid; dbPort = $dbPort; phpPid = $phpProc.Id; appPort = $appPort; botPid = $botPid }

        # --- окно программы ---
        Close-Splash
        $url = 'http://127.0.0.1:{0}/' -f $appPort
        Write-Log ('Открываю ' + $url)
        $appMode = Open-App $url $true
        if (-not $appMode) {
            # Нет Edge/Chrome: открыт обычный браузер, закрытие вкладки мы отследить не можем,
            # поэтому сервер оставляем работать — останавливается ярлыком «Остановить Qarz Pro».
            $owns = $false
            Show-Message ('Программа открыта в вашем браузере.' + "`r`n" + 'Когда закончите работу, нажмите в меню Пуск «Qarz Pro - остановить».') 'Information'
        }
        return 0
    } catch {
        Close-Splash
        Show-Error $_.Exception.Message
        return 1
    } finally {
        Close-Splash
        if ($owns) { Stop-All }
    }
}

# ============================ вход ============================
if ($Check) { Invoke-Check; exit 0 }
if ($Stop)  { Invoke-Stop;  exit 0 }
# Start-Main возвращает код выхода последним значением; всё лишнее, что функция могла случайно вывести
# раньше (в PowerShell функция возвращает ВЕСЬ неперехваченный вывод), отбрасываем.
$result = @(Start-Main)
$exitCode = 0
if ($result.Count -gt 0) { $exitCode = [int]$result[$result.Count - 1] }
exit $exitCode
