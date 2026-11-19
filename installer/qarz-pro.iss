; ===========================================================================
;  Qarz Pro — скрипт установщика (Inno Setup 6.3 или новее).
;
;  Собирается скриптом installer\build_installer.ps1 (он сам подготовит папку
;  stage и вызовет ISCC.exe) — руками этот файл запускать не нужно.
;  Подробности и порядок сборки: docs\INSTALLER.md.
;
;  Что делает готовый установщик:
;    - ставит программу в C:\QarzPro (папку можно сменить; путь БЕЗ пробелов и кириллицы);
;    - не требует прав администратора (кроме установки Visual C++, если её нет);
;    - создаёт ярлыки в меню «Пуск» и (по желанию) на рабочем столе;
;    - при обновлении заменяет только программу; данные (база, фото, настройки) не трогает;
;    - при удалении тоже оставляет данные — вдруг программа ещё понадобится.
;  Файл сохранён в UTF-8 с BOM — иначе кириллица в Inno Setup портится.
; ===========================================================================

#ifndef AppVersion
  #define AppVersion "1.0.0"
#endif
#ifndef StageDir
  #define StageDir "stage"
#endif
#define VcRedist AddBackslash(StageDir) + "vcredist\vc_redist.x64.exe"
#define PowerShell "{sys}\WindowsPowerShell\v1.0\powershell.exe"
#define LaunchArgs "-NoProfile -NonInteractive -WindowStyle Hidden -ExecutionPolicy Bypass -File """"{app}\launcher\launch.ps1""""

[Setup]
AppId={{6F0A5D3E-8B21-4C7A-9E14-2D5B7A3C9F60}
AppName=Qarz Pro
AppVerName=Qarz Pro {#AppVersion}
AppVersion={#AppVersion}
AppPublisher=Made in Moda
DefaultDirName=C:\QarzPro
DefaultGroupName=Qarz Pro
DisableProgramGroupPage=yes
PrivilegesRequired=lowest
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
OutputDir=output
OutputBaseFilename=QarzPro-Setup-{#AppVersion}
SetupIconFile={#StageDir}\launcher\app_icon.ico
UninstallDisplayIcon={app}\launcher\app_icon.ico
Compression=lzma2/max
SolidCompression=yes
WizardStyle=modern
AppMutex=QarzProRunning
CloseApplications=no
RestartApplications=no

[Languages]
Name: "russian"; MessagesFile: "compiler:Languages\Russian.isl"
Name: "english"; MessagesFile: "compiler:Default.isl"

[CustomMessages]
russian.PathWarn=Путь установки не должен содержать пробелов и русских букв (иначе PHP и база данных могут не запуститься).%n%nВыберите, например: C:\QarzPro
english.PathWarn=The install path must not contain spaces or non-English letters (PHP and the database may fail to start).%n%nFor example: C:\QarzPro
russian.DataKept=Программа удалена, но ваши данные СОХРАНЕНЫ:%n%n  %1\data  - база данных, копии, журналы%n  %1\qarz-pro\storage\uploads  - фото клиентов%n  %1\qarz-pro\public\uploads  - фото товаров%n%nЕсли они больше не нужны, удалите папку %1 вручную.
english.DataKept=The program was removed, but your data was KEPT:%n%n  %1\data  - database, backups, logs%n  %1\qarz-pro\storage\uploads  - client photos%n  %1\qarz-pro\public\uploads  - product photos%n%nIf you no longer need it, delete the folder %1 manually.
russian.VcRedistStatus=Установка компонентов Microsoft Visual C++...
english.VcRedistStatus=Installing Microsoft Visual C++ components...
russian.StopLink=Остановить Qarz Pro
english.StopLink=Stop Qarz Pro
russian.CheckLink=Проверка Qarz Pro
english.CheckLink=Check Qarz Pro
russian.DataLink=Папка с данными Qarz Pro
english.DataLink=Qarz Pro data folder

[Tasks]
Name: "desktopicon"; Description: "{cm:CreateDesktopIcon}"; GroupDescription: "{cm:AdditionalIcons}"

[Dirs]
; Папки с данными пользователя: создаём, но при удалении программы НИКОГДА не трогаем.
Name: "{app}\data"; Flags: uninsneveruninstall
Name: "{app}\qarz-pro\public\uploads\clients"; Flags: uninsneveruninstall
; Фото клиентов с этапа 5.5 — вне public (отдаются только после входа); старые переносятся из public\uploads\clients сами.
Name: "{app}\qarz-pro\storage\uploads\clients"; Flags: uninsneveruninstall
Name: "{app}\qarz-pro\public\uploads\products"; Flags: uninsneveruninstall
Name: "{app}\qarz-pro\storage\logs"; Flags: uninsneveruninstall

[Files]
Source: "{#StageDir}\qarz-pro\*"; DestDir: "{app}\qarz-pro"; Flags: recursesubdirs createallsubdirs ignoreversion
Source: "{#StageDir}\runtime\*"; DestDir: "{app}\runtime"; Flags: recursesubdirs createallsubdirs ignoreversion
Source: "{#StageDir}\launcher\*"; DestDir: "{app}\launcher"; Flags: recursesubdirs createallsubdirs ignoreversion
#if FileExists(VcRedist)
Source: "{#VcRedist}"; DestDir: "{tmp}"; Flags: deleteafterinstall; Check: VcRedistNeeded
#endif

[Icons]
Name: "{group}\Qarz Pro"; Filename: "{#PowerShell}"; Parameters: "{#LaunchArgs}"; WorkingDir: "{app}"; IconFilename: "{app}\launcher\app_icon.ico"
Name: "{autodesktop}\Qarz Pro"; Filename: "{#PowerShell}"; Parameters: "{#LaunchArgs}"; WorkingDir: "{app}"; IconFilename: "{app}\launcher\app_icon.ico"; Tasks: desktopicon
Name: "{group}\{cm:StopLink}"; Filename: "{#PowerShell}"; Parameters: "{#LaunchArgs} -Stop"; WorkingDir: "{app}"; IconFilename: "{app}\launcher\app_icon.ico"
Name: "{group}\{cm:CheckLink}"; Filename: "{#PowerShell}"; Parameters: "{#LaunchArgs} -Check"; WorkingDir: "{app}"; IconFilename: "{app}\launcher\app_icon.ico"
Name: "{group}\{cm:DataLink}"; Filename: "{app}\data"

[Run]
#if FileExists(VcRedist)
Filename: "{tmp}\vc_redist.x64.exe"; Parameters: "/install /quiet /norestart"; StatusMsg: "{cm:VcRedistStatus}"; Flags: shellexec waituntilterminated; Check: VcRedistNeeded
#endif
Filename: "{#PowerShell}"; Parameters: "{#LaunchArgs}"; Description: "{cm:LaunchProgram,Qarz Pro}"; Flags: nowait postinstall skipifsilent runhidden

[UninstallRun]
; Перед удалением останавливаем сервер и базу (заодно делается последняя копия).
Filename: "{#PowerShell}"; Parameters: "{#LaunchArgs} -Stop"; Flags: runhidden waituntilterminated; RunOnceId: "StopQarzPro"

[UninstallDelete]
; Удаляем то, что программа создаёт сама рядом с собой. Папки data, uploads и config\config.php НЕ перечислены —
; их Inno Setup не тронет.
Type: filesandordirs; Name: "{app}\runtime"
Type: filesandordirs; Name: "{app}\launcher"

[Code]
// Нужна ли установка Microsoft Visual C++ 2015-2022 (x64): без неё не запускаются ни PHP, ни MariaDB.
function VcRedistNeeded: Boolean;
var
  Installed, Bld: Cardinal;
begin
  Result := True;
  if RegQueryDWordValue(HKLM, 'SOFTWARE\Microsoft\VisualStudio\14.0\VC\Runtimes\x64', 'Installed', Installed) then
  begin
    if Installed = 1 then
    begin
      Result := False;
      // Совсем старая сборка (до VS2019) PHP не подойдёт — тогда ставим свежую.
      if RegQueryDWordValue(HKLM, 'SOFTWARE\Microsoft\VisualStudio\14.0\VC\Runtimes\x64', 'Bld', Bld) then
        if Bld < 30000 then
          Result := True;
    end;
  end;
end;

// Путь установки: только латиница, без пробелов.
function NextButtonClick(CurPageID: Integer): Boolean;
var
  Dir: String;
  I: Integer;
begin
  Result := True;
  if CurPageID = wpSelectDir then
  begin
    Dir := WizardDirValue;
    for I := 1 to Length(Dir) do
    begin
      if (Dir[I] = ' ') or (Ord(Dir[I]) > 127) then
      begin
        MsgBox(CustomMessage('PathWarn'), mbError, MB_OK);
        Result := False;
        Exit;
      end;
    end;
  end;
end;

procedure CurUninstallStepChanged(CurUninstallStep: TUninstallStep);
begin
  if (CurUninstallStep = usPostUninstall) and (not UninstallSilent) then
    MsgBox(FmtMessage(CustomMessage('DataKept'), [ExpandConstant('{app}')]), mbInformation, MB_OK);
end;
