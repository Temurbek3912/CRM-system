<#
.SYNOPSIS
    ShopBase — запуск установленной программы (ярлык «ShopBase» или с названием магазина, этап 7.10b).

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
      6. Пока программа открыта — значок в трее (возле часов): открыть ещё окно, папка с данными, «Выйти».
      7. Название и значок магазина (этап 7.10b): трей, окно «Запускаем…» и сообщения берут их из <данные>\brand
         (brand.json, shop.ico — пишет программа); ярлыки на рабочем столе и в «Пуске» пересоздаются с названием
         магазина, когда оно или логотип поменялись (список — brand\shortcuts.txt, по нему их убирает и удаление).

    Если программа уже запущена — просто открывает ещё одно окно.
    Обычно запускается через ShopBase.exe (installer\launcher\ShopBase.cs) — он не показывает окно консоли.

    Параметры:
      -Stop      остановить сервер и базу (ярлык «Остановить ShopBase»); с -Quiet — без сообщений (установщик)
      -Check     проверить компьютер и записать отчёт в <данные>\logs\check.txt (ярлык «Проверка ShopBase»)
      -OpenData  открыть папку с данными

    Где что лежит (этап 6: данные ОТДЕЛЬНО от программы — переживают переустановку и обновление):
      <папка установки>, по умолчанию C:\ShopBase:
        app\        сама программа (только код — её можно стереть и поставить заново)
        runtime\    PHP и MariaDB
      <данные>, по умолчанию C:\ProgramData\ShopBase (другое место — путь в файле <папка установки>\data-location.txt):
        mysql\ (база), backups\ (копии), logs\, config.php, db.secret (пароль базы),
        storage\ (фото клиентов, журналы, копии из программы), uploads\ (фото товаров, логотип магазина)

    Все ошибки пишутся в <данные>\logs\launcher.log; при сбое показывается окно с причиной.
    Файл рассчитан на Windows PowerShell 5.1 (есть в любой Windows 10/11) — без возможностей PowerShell 7.
#>
param(
    [switch]$Stop,
    [switch]$Check,
    [switch]$OpenData,
    [switch]$Quiet
)

$ErrorActionPreference = 'Stop'
try { [Console]::OutputEncoding = [System.Text.Encoding]::UTF8 } catch { }
try {
    Add-Type -AssemblyName System.Windows.Forms
    Add-Type -AssemblyName System.Drawing
} catch { }

# ============================ пути ============================
$Root       = Split-Path -Parent $PSScriptRoot            # например C:\ShopBase
$Project    = Join-Path $Root 'app'
$PhpDir     = Join-Path $Root 'runtime\php'
$DbDir      = Join-Path $Root 'runtime\mariadb'
$LegacyData = Join-Path $Root 'data'                      # до этапа 6 данные лежали внутри папки программы

# Папка данных — ВНЕ папки программы (этап 6). По умолчанию C:\ProgramData\ShopBase: путь без пробелов и кириллицы
# (имя пользователя Windows бывает русским — тогда MariaDB в AppData не запустится), не зависит от учётной записи
# и не трогается установщиком. Другое место (например, диск D:) — одной строкой в файле data-location.txt рядом с программой.
function Get-DataDir {
    $override = Join-Path $Root 'data-location.txt'
    if (Test-Path -LiteralPath $override) {
        try {
            $p = ([System.IO.File]::ReadAllText($override)).Trim()
            if ($p -and [System.IO.Path]::IsPathRooted($p)) { return $p.TrimEnd('\') }
        } catch { }
    }
    $base = $env:ProgramData
    if (-not $base) { $base = 'C:\ProgramData' }
    return (Join-Path $base 'ShopBase')
}

$DataDir    = Get-DataDir
$MysqlData  = Join-Path $DataDir 'mysql'
$AppStorage = Join-Path $DataDir 'storage'                # storage программы: фото клиентов, журналы, замки бота
$AppUploads = Join-Path $DataDir 'uploads'                # фото товаров и логотип магазина
$BrandDir   = Join-Path $DataDir 'brand'                  # shop.ico и brand.json от программы (7.10), shortcuts.txt — от лаунчера
$BrandJson  = Join-Path $BrandDir 'brand.json'
$BrandList  = Join-Path $BrandDir 'shortcuts.txt'
$BrandSync  = Join-Path $Project 'scripts\brand_sync.php'
$AppExe     = Join-Path $Root 'ShopBase.exe'
$AppIcon    = Join-Path $PSScriptRoot 'app_icon.ico'
$ConfigFile = Join-Path $DataDir 'config.php'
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

# Название и значок магазина (этап 7.10b): пока brand.json нет или в нём "custom": false — «ShopBase» и значок программы.
$script:BrandName   = 'ShopBase'
$script:BrandIcon   = $AppIcon
$script:BrandCustom = $false
$script:BrandInfo   = $null

# ======================= вспомогательные =======================
function Write-Log([string]$Message) {
    try {
        if (-not (Test-Path -LiteralPath $LogDir)) { New-Item -ItemType Directory -Force -Path $LogDir | Out-Null }
        $line = '{0:yyyy-MM-dd HH:mm:ss}  {1}' -f (Get-Date), $Message
        Add-Content -LiteralPath $LogFile -Value $line -Encoding UTF8
    } catch { }
}

function Show-Message([string]$Text, [string]$Icon) {
    if ($Quiet) { Write-Log ('(без окна) ' + $Text); return }
    try {
        [void][System.Windows.Forms.MessageBox]::Show($Text, $script:BrandName, 'OK', $Icon)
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

# ----------------------- папка данных (этап 6) -----------------------
# Папки внутри данных, которые нужны программе. Создаются при каждом запуске (если их нет).
function Get-DataSubdirs {
    return @($LogDir, $RunDir, $SessDir, $BackupDir,
        (Join-Path $AppStorage 'logs'), (Join-Path $AppStorage 'run'), (Join-Path $AppStorage 'backups'),
        (Join-Path $AppStorage 'uploads\clients'), (Join-Path $AppUploads 'products'), (Join-Path $AppUploads 'brand'),
        $BrandDir)
}

# В папке данных — пароль базы и персональные данные клиентов. C:\ProgramData по умолчанию даёт ЧТЕНИЕ всем
# пользователям компьютера, поэтому новой папке оставляем доступ только: текущий пользователь, SYSTEM, Администраторы.
function Protect-DataDir {
    try {
        $sid = [System.Security.Principal.WindowsIdentity]::GetCurrent().User.Value
        $null = & icacls.exe $DataDir /grant:r ('*' + $sid + ':(OI)(CI)F') '*S-1-5-18:(OI)(CI)F' '*S-1-5-32-544:(OI)(CI)F'
        if ($LASTEXITCODE -eq 0) {
            $null = & icacls.exe $DataDir /inheritance:r
        }
        Write-Log ('Доступ к папке данных ограничен (icacls, код ' + $LASTEXITCODE + ')')
    } catch {
        Write-Log ('Не удалось ограничить доступ к папке данных: ' + $_.Exception.Message)
    }
}

# Перенос папки или файла в папку данных (robocopy умеет между дисками и не теряет файлы при сбое посередине).
function Move-Into([string]$From, [string]$To) {
    if (-not (Test-Path -LiteralPath $From)) { return }
    if (Test-Path -LiteralPath $From -PathType Leaf) {
        if (-not (Test-Path -LiteralPath $To)) {
            New-Item -ItemType Directory -Force -Path (Split-Path -Parent $To) | Out-Null
            Copy-Item -LiteralPath $From -Destination $To
        }
        return
    }
    New-Item -ItemType Directory -Force -Path $To | Out-Null
    $null = & robocopy.exe $From $To /E /MOVE /XC /XN /XO /NFL /NDL /NJH /NJS /NP
    if ($LASTEXITCODE -ge 8) { throw ('Не удалось перенести ' + $From + ' в ' + $To + ' (robocopy, код ' + $LASTEXITCODE + ').') }
}

# Установки до этапа 6 хранили данные в <папка установки>\data, а фото и config.php — внутри папки программы
# (тогда она называлась qarz-pro). Один раз переносим всё в новую папку данных; потом старое место пустое.
function Move-LegacyData {
    if (Test-Path -LiteralPath $InitMarker) { return }
    if (-not (Test-Path -LiteralPath (Join-Path $LegacyData 'mysql.initialized'))) { return }
    $oldState = Join-Path $LegacyData 'run\state.json'
    $os = $null
    if (Test-Path -LiteralPath $oldState) {
        try { $os = Get-Content -LiteralPath $oldState -Raw | ConvertFrom-Json } catch { $os = $null }
    }
    if ($os -and ((Test-ProcAlive $os.dbPid @('mysqld', 'mariadbd')) -or (Test-ProcAlive $os.phpPid @('php')))) {
        throw 'Работает старая версия программы. Закройте её окно (или «Остановить» в меню Пуск) и запустите снова.'
    }
    Set-Splash 'Переношу ваши данные в новую папку (один раз)...'
    Write-Log ('Перенос данных из ' + $LegacyData + ' в ' + $DataDir)
    Move-Into $LegacyData $DataDir
    $oldProject = Join-Path $Root 'qarz-pro'
    Move-Into (Join-Path $oldProject 'storage\uploads\clients') (Join-Path $AppStorage 'uploads\clients')
    Move-Into (Join-Path $oldProject 'public\uploads\clients') (Join-Path $AppStorage 'uploads\clients')
    Move-Into (Join-Path $oldProject 'public\uploads\products') (Join-Path $AppUploads 'products')
    Move-Into (Join-Path $oldProject 'config\config.php') $ConfigFile
    Clear-State
}

function Initialize-DataDir {
    if (-not (Test-Path -LiteralPath $DataDir)) {
        New-Item -ItemType Directory -Force -Path $DataDir | Out-Null
        Protect-DataDir
    }
    Move-LegacyData
    foreach ($d in (Get-DataSubdirs)) {
        if (-not (Test-Path -LiteralPath $d)) { New-Item -ItemType Directory -Force -Path $d | Out-Null }
    }
}

# Программа (PHP-сервер, setup.php, бот) узнаёт, где данные, из переменных окружения — см. app/Core/Paths.php.
function Set-AppEnv {
    $env:QARZ_CONFIG      = $ConfigFile
    $env:QARZ_STORAGE_DIR = $AppStorage
    $env:QARZ_UPLOADS_DIR = $AppUploads
    $env:QARZ_BRAND_DIR   = $BrandDir
}

# ----------------------- название и значок магазина (этап 7.10b) -----------------------
# brand.json и shop.ico пишет программа (App\Services\BrandIcon) при сохранении «Магазин и логотип», в мастере и при
# каждом запуске (scripts\brand_sync.php). Испорченный файл, пустое название или значок, который Windows не открывает, —
# остаёмся на «ShopBase» и значке программы: запуск из-за значка не должен ломаться.
function Read-Brand {
    $script:BrandName   = 'ShopBase'
    $script:BrandIcon   = $AppIcon
    $script:BrandCustom = $false
    $script:BrandInfo   = $null
    if (-not (Test-Path -LiteralPath $BrandJson)) { return }
    try {
        $b = [System.IO.File]::ReadAllText($BrandJson, [System.Text.Encoding]::UTF8) | ConvertFrom-Json
    } catch {
        Write-Log ('brand.json не читается: ' + $_.Exception.Message)
        return
    }
    $script:BrandInfo = $b
    if (-not $b.custom) { return }
    $name = ('' + $b.name).Trim()
    if ($name) { $script:BrandName = $name }
    $script:BrandCustom = $true
    $ico = Join-Path $BrandDir 'shop.ico'
    if ($b.icon -and (Test-Path -LiteralPath $ico)) {
        try {
            # Заголовок ICO: 00 00 01 00 и хотя бы один кадр.
            $head = New-Object byte[] 6
            $fs = [System.IO.File]::OpenRead($ico)
            try { [void]$fs.Read($head, 0, 6) } finally { $fs.Dispose() }
            if ($head[0] -ne 0 -or $head[1] -ne 0 -or $head[2] -ne 1 -or $head[3] -ne 0 -or ($head[4] + $head[5]) -eq 0) { throw 'не ICO' }
            $script:BrandIcon = $ico
        } catch {
            Write-Log ('shop.ico не открывается, оставляю значок программы: ' + $_.Exception.Message)
        }
    }
}

# Кадры значка — PNG (так их пишут BrandIcon и make_icon.php). System.Drawing.Icon в .NET Framework такие кадры
# читает неверно (в трее вместо логотипа — «шум»), поэтому PNG достаём из ICO сами: кадр не меньше нужного размера
# (или самый большой), уменьшаем и делаем из него значок через GetHicon.
function Get-BrandImage([int]$Size = 256) {
    foreach ($path in @($script:BrandIcon, $AppIcon)) {
        if (-not $path -or -not (Test-Path -LiteralPath $path)) { continue }
        try {
            $bytes = [System.IO.File]::ReadAllBytes($path)
            $count = [BitConverter]::ToUInt16($bytes, 4)
            $best = -1
            $bestSize = 0
            for ($i = 0; $i -lt $count; $i++) {
                $e = 6 + 16 * $i
                $w = [int]$bytes[$e]
                if ($w -eq 0) { $w = 256 }
                $better = ($best -lt 0) -or ($bestSize -lt $Size -and $w -gt $bestSize) -or ($w -ge $Size -and $w -lt $bestSize)
                if ($better) { $bestSize = $w; $best = $e }
            }
            if ($best -ge 0) {
                $len = [BitConverter]::ToInt32($bytes, $best + 8)
                $off = [BitConverter]::ToInt32($bytes, $best + 12)
                if ($bytes[$off] -eq 0x89 -and $bytes[$off + 1] -eq 0x50) {
                    $ms = New-Object System.IO.MemoryStream(, $bytes[$off..($off + $len - 1)])
                    return [System.Drawing.Image]::FromStream($ms)
                }
            }
            return (New-Object System.Drawing.Icon($path, $Size, $Size)).ToBitmap()
        } catch { }
    }
    return $null
}

# Значок нужного размера: трей — SmallIconSize (16–24 px), окно — 32 px. Не вышло — стандартный значок Windows.
function Get-BrandIcon([int]$Size) {
    if ($Size -le 0) { $Size = 32 }
    try {
        $img = Get-BrandImage $Size
        if ($img) {
            $bmp = New-Object System.Drawing.Bitmap($Size, $Size, [System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
            $g = [System.Drawing.Graphics]::FromImage($bmp)
            $g.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
            $g.PixelOffsetMode = [System.Drawing.Drawing2D.PixelOffsetMode]::HighQuality
            $g.DrawImage($img, 0, 0, $Size, $Size)
            $g.Dispose()
            return [System.Drawing.Icon]::FromHandle($bmp.GetHicon())
        }
    } catch {
        Write-Log ('Значок ' + $Size + ' px не получился: ' + $_.Exception.Message)
    }
    return [System.Drawing.SystemIcons]::Application
}

# Программа уже знает название и логотип, а brand-файлов нет (название задано до 7.10) или они от прошлой версии —
# пишем их сейчас. Нужна работающая база (после setup.php); сбой не мешает запуску.
function Sync-Brand {
    if (-not (Test-Path -LiteralPath $BrandSync)) { return }
    try {
        $code = Invoke-Hidden $Php @('-c', ('"{0}"' -f $PhpIni), ('"{0}"' -f $BrandSync)) 'brand'
        if ($code -ne 0) { Write-Log ('brand_sync.php: код ' + $code + ' - значок магазина не обновлён') }
    } catch {
        Write-Log ('brand_sync.php не запустился: ' + $_.Exception.Message)
    }
}

# Сообщить Проводнику, что значки поменялись (SHChangeNotify) — рабочий стол обновится без перезагрузки.
function Send-IconsChanged {
    try {
        if (-not ('ShopBaseShell' -as [type])) {
            Add-Type -Namespace '' -Name 'ShopBaseShell' -MemberDefinition @'
[System.Runtime.InteropServices.DllImport("shell32.dll")]
public static extern void SHChangeNotify(int wEventId, uint uFlags, System.IntPtr dwItem1, System.IntPtr dwItem2);
'@
        }
        # SHCNE_ASSOCCHANGED, SHCNF_IDLIST: Проводник перечитывает значки ярлыков.
        [ShopBaseShell]::SHChangeNotify(0x08000000, 0, [System.IntPtr]::Zero, [System.IntPtr]::Zero)
    } catch {
        Write-Log ('SHChangeNotify: ' + $_.Exception.Message)
    }
}

# Записанный список ярлыков: первая строка «fingerprint=…», дальше — полные пути созданных .lnk.
# Его же читает удаление программы (installer\shopbase.iss) — чтобы убрать и переименованные ярлыки.
function Read-ShortcutList {
    $res = @{ Fingerprint = ''; Paths = @() }
    if (-not (Test-Path -LiteralPath $BrandList)) { return $res }
    try {
        foreach ($line in [System.IO.File]::ReadAllLines($BrandList, [System.Text.Encoding]::UTF8)) {
            $t = $line.Trim()
            if ($t.StartsWith('fingerprint=')) { $res.Fingerprint = $t.Substring(12) }
            elseif ($t -like '*.lnk') { $res.Paths += $t }
        }
    } catch { }
    return $res
}

# Ярлыки установщика (этап 6) — их заменяют ярлыки с названием магазина. Имена — как в [CustomMessages] shopbase.iss.
function Get-DefaultShortcuts([string]$Desktop, [string]$Programs, [string]$Startup) {
    $group = Join-Path $Programs 'ShopBase'
    $list = @((Join-Path $Desktop 'ShopBase.lnk'), (Join-Path $Startup 'ShopBase.lnk'), (Join-Path $group 'ShopBase.lnk'))
    foreach ($n in @('Остановить ShopBase', 'Проверка ShopBase', 'Папка с данными ShopBase', 'Stop ShopBase', 'Check ShopBase', 'ShopBase data folder')) {
        $list += (Join-Path $group ($n + '.lnk'))
    }
    return $list
}

function Test-SamePath([string]$A, [string]$B) {
    return [string]::Equals($A.TrimEnd('\'), $B.TrimEnd('\'), [System.StringComparison]::OrdinalIgnoreCase)
}

# Ярлыки на рабочем столе, в «Пуске» и в автозапуске — с названием и значком магазина. Делается, только когда
# отпечаток в brand.json не совпал с записанным в shortcuts.txt, или на месте старые ярлыки «ShopBase» (их снова
# поставил установщик при обновлении), или пропал главный ярлык в «Пуске». Ярлык на рабочем столе и в автозапуске
# ставится, только если там уже был ярлык программы (удалил человек — не возвращаем). Ярлык, закреплённый на панели
# задач, Windows обновлять не даёт — это написано в «Магазин и логотип».
function Update-Shortcuts {
    $b = $script:BrandInfo
    if (-not $b) { return }
    if ($b.PSObject.Properties['shortcuts'] -and (-not $b.shortcuts)) { return }   # выключатель в «Магазин и логотип»
    if (-not (Test-Path -LiteralPath $AppExe)) { return }                          # не установленная программа
    $old = Read-ShortcutList
    if (-not $script:BrandCustom -and $old.Paths.Count -eq 0) { return }          # названия нет и ничего не меняли

    $desktop  = [Environment]::GetFolderPath('Desktop')
    $programs = [Environment]::GetFolderPath('Programs')
    $startup  = [Environment]::GetFolderPath('Startup')
    if (-not $desktop -or -not $programs) { return }

    $name = 'ShopBase'
    $fp   = 'default'
    if ($script:BrandCustom) {
        $name = ('' + $b.shortcut).Trim()
        if (-not $name) { $name = 'ShopBase' }
        $fp = ('' + $b.fingerprint).Trim()
    }
    $group = Join-Path $programs $name
    $want = @(
        @{ Path = (Join-Path $group ($name + '.lnk')); Args = '' },
        @{ Path = (Join-Path $group ('Остановить ' + $name + '.lnk')); Args = '-Stop' },
        @{ Path = (Join-Path $group ('Проверка ' + $name + '.lnk')); Args = '-Check' },
        @{ Path = (Join-Path $group ('Папка с данными ' + $name + '.lnk')); Args = '-OpenData' }
    )
    $candidates = @(Get-DefaultShortcuts $desktop $programs $startup) + $old.Paths
    $hadDesktop = $false
    $hadStartup = $false
    foreach ($c in $candidates) {
        if (-not (Test-Path -LiteralPath $c)) { continue }
        $dir = Split-Path -Parent $c
        if (Test-SamePath $dir $desktop) { $hadDesktop = $true }
        if ($startup -and (Test-SamePath $dir $startup)) { $hadStartup = $true }
    }
    if ($hadDesktop) { $want += @{ Path = (Join-Path $desktop ($name + '.lnk')); Args = '' } }
    if ($hadStartup) { $want += @{ Path = (Join-Path $startup ($name + '.lnk')); Args = '' } }

    $stale = @()
    foreach ($c in $candidates) {
        $keep = $false
        foreach ($w in $want) { if (Test-SamePath $c $w.Path) { $keep = $true } }
        if (-not $keep -and (Test-Path -LiteralPath $c)) { $stale += $c }
    }
    $needed = ($old.Fingerprint -ne $fp) -or ($stale.Count -gt 0) -or (-not (Test-Path -LiteralPath $want[0].Path))
    if (-not $needed) { return }

    # Значок ярлыка — копия shop.ico с отпечатком в имени: Проводник кэширует значки по пути файла, и при том же
    # пути после смены логотипа на рабочем столе остался бы старый значок.
    $iconLoc = $AppExe + ',0'
    if ($script:BrandCustom -and -not (Test-SamePath $script:BrandIcon $AppIcon)) {
        $copy = Join-Path $BrandDir ('shortcut-' + $fp + '.ico')
        try {
            Copy-Item -LiteralPath $script:BrandIcon -Destination $copy -Force
            $iconLoc = $copy + ',0'
        } catch {
            Write-Log ('Значок для ярлыков не скопирован: ' + $_.Exception.Message)
        }
    }

    Write-Log ('Обновляю ярлыки: «' + $name + '» (отпечаток ' + $fp + ')')
    foreach ($s in $stale) {
        Remove-Item -LiteralPath $s -Force -ErrorAction SilentlyContinue
        Write-Log ('  убран ' + $s)
    }
    # Опустевшие папки в «Пуске» (прежняя «ShopBase» или прошлое название) — убираем; сам «Пуск» не трогаем.
    foreach ($s in $stale) {
        $dir = Split-Path -Parent $s
        if ((Test-SamePath $dir $programs) -or (Test-SamePath $dir $desktop)) { continue }
        if (-not $dir.StartsWith($programs.TrimEnd('\') + '\', [System.StringComparison]::OrdinalIgnoreCase)) { continue }
        if ((Test-Path -LiteralPath $dir) -and -not (Get-ChildItem -LiteralPath $dir -Force | Select-Object -First 1)) {
            Remove-Item -LiteralPath $dir -Force -ErrorAction SilentlyContinue
        }
    }

    $made = @()
    $wsh = New-Object -ComObject WScript.Shell
    foreach ($w in $want) {
        try {
            $dir = Split-Path -Parent $w.Path
            if (-not (Test-Path -LiteralPath $dir)) { New-Item -ItemType Directory -Force -Path $dir | Out-Null }
            if (Test-Path -LiteralPath $w.Path) { Remove-Item -LiteralPath $w.Path -Force }
            $lnk = $wsh.CreateShortcut($w.Path)
            $lnk.TargetPath = $AppExe
            $lnk.Arguments = $w.Args
            $lnk.WorkingDirectory = $Root
            $lnk.IconLocation = $iconLoc
            $lnk.Description = $script:BrandName
            $lnk.Save()
            $made += $w.Path
            Write-Log ('  создан ' + $w.Path)
        } catch {
            Write-Log ('Ярлык не создан: ' + $w.Path + ' - ' + $_.Exception.Message)
        }
    }
    try { [void][System.Runtime.InteropServices.Marshal]::ReleaseComObject($wsh) } catch { }

    $lines = @('fingerprint=' + $fp) + $made
    # С меткой BOM: удаление программы (Inno Setup, LoadStringsFromFile) так верно читает русские имена ярлыков.
    [System.IO.File]::WriteAllText($BrandList, (($lines -join "`r`n") + "`r`n"), (New-Object System.Text.UTF8Encoding($true)))
    # Старые копии значка для ярлыков больше не нужны.
    Get-ChildItem -LiteralPath $BrandDir -Filter 'shortcut-*.ico' -ErrorAction SilentlyContinue |
        Where-Object { -not $iconLoc.StartsWith($_.FullName, [System.StringComparison]::OrdinalIgnoreCase) } |
        Remove-Item -Force -ErrorAction SilentlyContinue
    Send-IconsChanged
}

# Ярлыки не должны мешать запуску ни при какой ошибке.
function Update-ShortcutsSafe {
    try { Update-Shortcuts } catch { Write-Log ('Ярлыки не обновлены: ' + $_.Exception.Message) }
}

function Pump {
    try { [System.Windows.Forms.Application]::DoEvents() } catch { }
}

function Show-Splash([string]$Text) {
    try {
        $f = New-Object System.Windows.Forms.Form
        $f.Text = $script:BrandName
        $f.FormBorderStyle = 'FixedDialog'
        $f.StartPosition = 'CenterScreen'
        $f.ControlBox = $false
        $f.TopMost = $true
        $f.ClientSize = New-Object System.Drawing.Size(440, 112)
        $f.Icon = Get-BrandIcon 0

        # Логотип магазина (или значок программы) слева — окно сразу «своё».
        $pic = New-Object System.Windows.Forms.PictureBox
        $pic.Location = New-Object System.Drawing.Point(20, 20)
        $pic.Size = New-Object System.Drawing.Size(48, 48)
        $pic.SizeMode = 'Zoom'
        $pic.Image = Get-BrandImage

        $l = New-Object System.Windows.Forms.Label
        $l.AutoSize = $false
        $l.Location = New-Object System.Drawing.Point(82, 18)
        $l.Size = New-Object System.Drawing.Size(338, 48)
        $l.Text = $Text

        $p = New-Object System.Windows.Forms.ProgressBar
        $p.Style = 'Marquee'
        $p.MarqueeAnimationSpeed = 30
        $p.Location = New-Object System.Drawing.Point(82, 76)
        $p.Size = New-Object System.Drawing.Size(338, 18)

        $f.Controls.Add($pic)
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
        '; Создаётся автоматически при каждом запуске ShopBase - руками не править.',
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

function Get-WindowsUtcOffset {
    try {
        $o = [System.TimeZoneInfo]::Local.GetUtcOffset([DateTime]::Now)
        $sign = '+'
        if ($o.Ticks -lt 0) { $sign = '-'; $o = $o.Negate() }
        return ('{0}{1:00}:{2:00}' -f $sign, $o.Hours, $o.Minutes)
    } catch {
        return '+05:00'
    }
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
        # Пояс базы по умолчанию — как у Windows; программа всё равно ставит пояс магазина каждой своей сессии
        # (Настройки → Магазин, app/Core/Clock.php), так что сроки рассрочек от этой строки не зависят.
        ("default-time-zone='{0}'" -f (Get-WindowsUtcOffset)),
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
        if ($Wait) { Wait-AppClosed $Url }
        return $true
    }
    Start-Process $Url | Out-Null
    return $false
}

# Пауза, во время которой окна (трей, сообщения) продолжают откликаться.
function Wait-Pumping([int]$Milliseconds) {
    $until = (Get-Date).AddMilliseconds($Milliseconds)
    while ((Get-Date) -lt $until) {
        Pump
        Start-Sleep -Milliseconds 100
    }
}

# Закрыть окна программы (процессы браузера с нашим профилем) — пункт «Выйти» в трее.
function Close-AppWindows {
    try {
        $needle = '*' + $BrowserDir + '*'
        $mine = @(Get-CimInstance Win32_Process -Filter "Name='msedge.exe' OR Name='chrome.exe'" -ErrorAction Stop |
            Where-Object { $_.CommandLine -and ($_.CommandLine -like $needle) })
        foreach ($p in $mine) { Stop-Process -Id $p.ProcessId -Force -ErrorAction SilentlyContinue }
    } catch { }
}

# Значок в трее (этап 6): видно, что программа работает, и есть понятный способ выйти, даже если окно потерялось.
function New-TrayIcon([string]$Url) {
    try {
        $script:AppUrl = $Url
        $script:ExitRequested = $false
        $tray = New-Object System.Windows.Forms.NotifyIcon
        # 32 px: Windows сам уменьшит до размера трея (16–24 px при масштабе 100–150 %) — чётче, чем растянутые 16.
        $tray.Icon = Get-BrandIcon 32
        $running = $script:BrandName + ' работает'
        # Подсказка значка в трее — не длиннее 63 символов (иначе .NET Framework бросает ошибку).
        if ($running.Length -gt 63) { $running = $running.Substring(0, 60) + '...' }
        $tray.Text = $running
        $menu = New-Object System.Windows.Forms.ContextMenuStrip
        $open = $menu.Items.Add('Открыть окно ' + $script:BrandName)
        $open.Font = New-Object System.Drawing.Font($open.Font, [System.Drawing.FontStyle]::Bold)
        $open.Add_Click({ [void](Open-App $script:AppUrl $false) })
        $data = $menu.Items.Add('Папка с данными и копиями')
        $data.Add_Click({ Start-Process explorer.exe -ArgumentList ('"{0}"' -f $DataDir) })
        [void]$menu.Items.Add((New-Object System.Windows.Forms.ToolStripSeparator))
        $quit = $menu.Items.Add('Выйти из ' + $script:BrandName)
        $quit.Add_Click({
            $answer = [System.Windows.Forms.MessageBox]::Show(
                ('Закрыть ' + $script:BrandName + '?' + "`r`n" + 'Несохранённые формы в окне программы пропадут. Копия базы сохранится.'),
                $script:BrandName, 'YesNo', 'Question')
            if ($answer -eq 'Yes') { $script:ExitRequested = $true }
        })
        $tray.ContextMenuStrip = $menu
        $tray.Add_DoubleClick({ [void](Open-App $script:AppUrl $false) })
        $tray.Visible = $true
        Write-Log ('Значок в трее: «' + $running + '», значок ' + $script:BrandIcon)
        $tray.ShowBalloonTip(4000, $running,
            'Закончили работу — закройте окно программы или нажмите здесь правой кнопкой → «Выйти».', 'Info')
        return $tray
    } catch {
        Write-Log ('Значок в трее не создан: ' + $_.Exception.Message)
        return $null
    }
}

# Ждёт, пока все окна программы закрыты (или выбран «Выйти» в трее).
function Wait-AppClosed([string]$Url) {
    $tray = New-TrayIcon $Url
    try {
        # Даём браузеру время появиться в списке процессов, затем ждём, пока их не останется.
        Wait-Pumping 4000
        $gone = 0
        while ($gone -lt 3) {
            if ($script:ExitRequested) {
                Write-Log 'Выход по команде из трея'
                Close-AppWindows
                break
            }
            if ((Get-ProfileProcessCount) -eq 0) { $gone++ } else { $gone = 0 }
            Wait-Pumping 1000
        }
    } finally {
        if ($tray) {
            try { $tray.Visible = $false; $tray.Dispose() } catch { }
        }
    }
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

    $rows.Add('ShopBase - проверка компьютера, ' + (Get-Date -Format 'yyyy-MM-dd HH:mm'))
    $rows.Add('Windows: ' + [Environment]::OSVersion.VersionString + ', PowerShell ' + $PSVersionTable.PSVersion)
    $rows.Add('Папка установки: ' + $Root)
    $rows.Add('Папка данных: ' + $DataDir)
    $rows.Add('')

    foreach ($pathToCheck in @($Root, $DataDir)) {
        $badPath = $false
        foreach ($ch in $pathToCheck.ToCharArray()) { if ($ch -eq ' ' -or [int]$ch -gt 127) { $badPath = $true } }
        Add-Row (-not $badPath) ('В пути нет пробелов и кириллицы (иначе PHP/MariaDB могут не запуститься): ' + $pathToCheck)
    }

    Add-Row (Test-Path -LiteralPath (Join-Path $Project 'public\index.php')) 'Файлы программы (app\public\index.php)'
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
        Add-Row $true ('В папку данных можно писать: ' + $DataDir)
    } catch {
        Add-Row $false ('В папку данных нельзя писать: ' + $DataDir)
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
    Read-Brand
    $st = Read-State
    if (-not $st) {
        Close-AppWindows
        Show-Message ($script:BrandName + ' сейчас не запущен.') 'Information'
        return
    }
    Stop-All
    # Окна программы без сервера бесполезны — закрываем; основной экземпляр лаунчера увидит это и завершится,
    # освободив мьютекс ShopBaseRunning (его ждёт установщик при обновлении).
    Close-AppWindows
    for ($i = 0; $i -lt 30; $i++) {
        $m = $null
        if (-not [System.Threading.Mutex]::TryOpenExisting('ShopBaseRunning', [ref]$m)) { break }
        $m.Dispose()
        Start-Sleep -Milliseconds 500
    }
    Show-Message ($script:BrandName + ' остановлен. Копия базы сохранена в папке ' + $BackupDir) 'Information'
}

# ======================== обычный запуск ========================
function Start-Main {
    $owns = $false
    try {
        Initialize-DataDir
        Set-AppEnv
        Read-Brand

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
        $script:Mutex = New-Object System.Threading.Mutex($false, 'ShopBaseRunning', [ref]$created)
        if (-not $created) {
            Write-Log 'Запуск уже идёт в другом экземпляре - жду, пока он закончится'
            Show-Splash ($script:BrandName + ' уже запускается, подождите...' + "`r`n" + $script:BrandName + ' ishga tushmoqda, kuting...')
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
            throw ('Программа так и не запустилась. Нажмите в меню Пуск «Остановить ' + $script:BrandName + '» и запустите снова.')
        }

        foreach ($need in @($Php, $Mysqld, $InstallDb, $DbClient)) {
            if (-not $need -or -not (Test-Path -LiteralPath $need)) {
                throw 'Не найдены файлы программы (PHP или база данных). Переустановите ShopBase.'
            }
        }

        Show-Splash ($script:BrandName + ' запускается...' + "`r`n" + $script:BrandName + ' ishga tushmoqda...')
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
            throw ('Не удалось подготовить базу данных. Подробности - в файлах setup.out.log и launcher.log в папке ' + $LogDir)
        }

        # --- название и значок магазина (7.10b): brand-файлы для старых установок, ярлыки с новым именем ---
        Sync-Brand
        Read-Brand
        if ($script:Splash) {
            try {
                $script:Splash.Text = $script:BrandName
                $script:Splash.Icon = Get-BrandIcon 0
                foreach ($c in $script:Splash.Controls) { if ($c -is [System.Windows.Forms.PictureBox]) { $c.Image = Get-BrandImage } }
                Pump
            } catch { }
        }
        Update-ShortcutsSafe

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
            throw ('Веб-сервер не запустился. Запустите ярлык «Проверка ' + $script:BrandName + '» - он покажет, чего не хватает.')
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
        # Окно закрыли сами (не «Остановить»/установщик — те стирают state.json): название могли поменять за время
        # работы — обновляем ярлыки сразу, не дожидаясь следующего запуска.
        if ($appMode -and (Read-State)) {
            Read-Brand
            Update-ShortcutsSafe
        }
        if (-not $appMode) {
            # Нет Edge/Chrome: открыт обычный браузер, закрытие вкладки мы отследить не можем,
            # поэтому сервер оставляем работать — останавливается ярлыком «Остановить <магазин>».
            $owns = $false
            Show-Message ('Программа открыта в вашем браузере.' + "`r`n" + 'Когда закончите работу, нажмите в меню Пуск «Остановить ' + $script:BrandName + '».') 'Information'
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
if ($OpenData) {
    if (-not (Test-Path -LiteralPath $DataDir)) { New-Item -ItemType Directory -Force -Path $DataDir | Out-Null; Protect-DataDir }
    Start-Process explorer.exe -ArgumentList ('"{0}"' -f $DataDir)
    exit 0
}
# Start-Main возвращает код выхода последним значением; всё лишнее, что функция могла случайно вывести
# раньше (в PowerShell функция возвращает ВЕСЬ неперехваченный вывод), отбрасываем.
$result = @(Start-Main)
$exitCode = 0
if ($result.Count -gt 0) { $exitCode = [int]$result[$result.Count - 1] }
exit $exitCode
