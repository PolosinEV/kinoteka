; Установщик Кинотеки для Windows. Сборка: build.ps1 (он скачивает компоненты в output\stage и запускает Inno Setup)
; Тихая установка: kinoteka-setup-X.Y.Z.exe /VERYSILENT /NASHOST=192.168.1.10 /NASPATH=Movies /ADMINPASS=пароль [/DB=kinoteka] [/PORT=80] [/KPKEY=ключ] [/SAMPLES=1] [/LANG=en]
#define Version Trim(FileRead(FileOpen("..\web\VERSION")))

[Setup]
AppId={{6E0B4C5D-3B0B-4F0E-9D53-7A1C5C0F2A61}
AppName={cm:AppTitle}
AppVersion={#Version}
AppVerName={cm:AppTitle} {#Version}
DefaultDirName={autopf}\Kinoteka
DefaultGroupName={cm:AppTitle}
DisableProgramGroupPage=yes
DisableDirPage=no
DisableWelcomePage=no
PrivilegesRequired=admin
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
MinVersion=10.0.15063
CloseApplications=no
Compression=lzma2/max
SolidCompression=yes
OutputDir=output
OutputBaseFilename=kinoteka-setup-{#Version}
WizardStyle=modern
WizardImageFile=images\wizard.png
WizardSmallImageFile=images\small.png
SetupIconFile=images\kinoteka.ico
UninstallDisplayIcon={app}\setup\kinoteka.ico
UninstallDisplayName={cm:AppTitle}
VersionInfoVersion={#Version}

; Новый язык: строка здесь, тексты в lang\<код>.isl и lang\<код>.php, постеры примеров в samples\<код>
[Languages]
Name: "ru"; MessagesFile: "compiler:Languages\Russian.isl,lang\ru.isl"
Name: "en"; MessagesFile: "compiler:Default.isl,lang\en.isl"

[InstallDelete]
Type: filesandordirs; Name: "{app}\apache"
Type: filesandordirs; Name: "{app}\php"
Type: filesandordirs; Name: "{app}\mariadb"
Type: filesandordirs; Name: "{app}\setup"
Type: filesandordirs; Name: "{app}\www\lib"
Type: filesandordirs; Name: "{app}\www\admin"
Type: filesandordirs; Name: "{app}\www\migrations"
Type: filesandordirs; Name: "{app}\www\lang"
; ярлыки могли быть на другом языке
Type: files; Name: "{group}\*.url"
Type: files; Name: "{group}\*.lnk"

[Files]
Source: "output\stage\vc_redist.x64.exe"; DestDir: "{tmp}"; Flags: deleteafterinstall
Source: "output\stage\apache\*"; DestDir: "{app}\apache"; Flags: recursesubdirs ignoreversion
Source: "output\stage\php\*"; DestDir: "{app}\php"; Flags: recursesubdirs ignoreversion
Source: "output\stage\mariadb\*"; DestDir: "{app}\mariadb"; Flags: recursesubdirs ignoreversion
Source: "..\web\*"; Excludes: "config.php,\install"; DestDir: "{app}\www"; Flags: recursesubdirs ignoreversion
Source: "..\web\.htaccess"; DestDir: "{app}\www"; Flags: ignoreversion
Source: "setup.php"; DestDir: "{app}\setup"; Flags: ignoreversion
Source: "conf\*"; DestDir: "{app}\setup\conf"; Flags: ignoreversion
Source: "samples\*"; DestDir: "{app}\setup\samples"; Flags: recursesubdirs ignoreversion
Source: "lang\*.php"; DestDir: "{app}\setup\lang"; Flags: ignoreversion
Source: "images\kinoteka.ico"; DestDir: "{app}\setup"; Flags: ignoreversion
Source: "THIRD-PARTY.txt"; DestDir: "{app}"; Flags: ignoreversion

[Icons]
Name: "{group}\{cm:AppTitle}"; Filename: "http://localhost:{code:SitePort}/"; IconFilename: "{app}\setup\kinoteka.ico"
Name: "{group}\{cm:IconAdmin}"; Filename: "http://localhost:{code:SitePort}/admin/"; IconFilename: "{app}\setup\kinoteka.ico"
Name: "{group}\{cm:IconSettings}"; Filename: "{sys}\WindowsPowerShell\v1.0\powershell.exe"; Parameters: "-NoProfile -WindowStyle Hidden -Command ""Start-Process notepad.exe -ArgumentList '\""{app}\www\config.php\""' -Verb RunAs"""; IconFilename: "{sys}\notepad.exe"
Name: "{group}\{cm:IconRemove}"; Filename: "{uninstallexe}"

[Run]
Filename: "http://localhost:{code:SitePort}/"; Description: "{cm:RunOpen}"; Flags: postinstall shellexec nowait skipifsilent

[UninstallDelete]
Type: filesandordirs; Name: "{app}\apache"
Type: filesandordirs; Name: "{app}\php"
Type: filesandordirs; Name: "{app}\mariadb"
Type: filesandordirs; Name: "{app}\setup"
Type: filesandordirs; Name: "{app}\data\logs"
Type: filesandordirs; Name: "{app}\data\tmp"
Type: filesandordirs; Name: "{app}\data\sessions"
Type: dirifempty; Name: "{app}"

[Code]
var
  NasPage, SitePage, KeyPage, PassPage: TInputQueryWizardPage;
  SamplesPage: TInputOptionWizardPage;
  KeyLink: TNewStaticText;
  SiteUrl: String;
  SetupFailed: Boolean;

{ В выбранной папке уже есть Кинотека: ничего не спрашиваем и сохраняем данные }
function IsUpdate: Boolean;
begin
  Result := FileExists(AddBackslash(WizardDirValue) + 'www\config.php') and DirExists(AddBackslash(WizardDirValue) + 'data\mysql\mysql');
end;

procedure OpenKeySite(Sender: TObject);
var Code: Integer;
begin
  ShellExecAsOriginalUser('open', 'https://kinopoiskapiunofficial.tech', '', '', SW_SHOWNORMAL, ewNoWait, Code);
end;

procedure InitializeWizard;
begin
  NasPage := CreateInputQueryPage(wpSelectDir, CustomMessage('NasTitle'), CustomMessage('NasSub'),
    CustomMessage('NasText'));
  NasPage.Add(CustomMessage('NasHost'), False);
  NasPage.Add(CustomMessage('NasPath'), False);
  NasPage.Values[0] := ExpandConstant('{param:NASHOST|}');
  NasPage.Values[1] := ExpandConstant('{param:NASPATH|}');

  SitePage := CreateInputQueryPage(NasPage.ID, CustomMessage('SiteTitle'), CustomMessage('SiteSub'),
    CustomMessage('SiteText'));
  SitePage.Add(CustomMessage('SiteDb'), False);
  SitePage.Add(CustomMessage('SitePortLabel'), False);
  SitePage.Values[0] := ExpandConstant('{param:DB|kinoteka}');
  SitePage.Values[1] := ExpandConstant('{param:PORT|80}');

  KeyPage := CreateInputQueryPage(SitePage.ID, CustomMessage('KeyTitle'), CustomMessage('KeySub'),
    CustomMessage('KeyText'));
  KeyPage.Add(CustomMessage('KeyLabel'), False);
  KeyPage.Values[0] := ExpandConstant('{param:KPKEY|}');
  KeyLink := TNewStaticText.Create(KeyPage);
  KeyLink.Parent := KeyPage.Surface;
  KeyLink.Caption := 'kinopoiskapiunofficial.tech';
  KeyLink.Cursor := crHand;
  KeyLink.Font.Color := $B06000;
  KeyLink.Font.Style := [fsUnderline];
  KeyLink.Top := KeyPage.Edits[0].Top + KeyPage.Edits[0].Height + ScaleY(12);
  KeyLink.OnClick := @OpenKeySite;

  PassPage := CreateInputQueryPage(KeyPage.ID, CustomMessage('PassTitle'), CustomMessage('PassSub'),
    CustomMessage('PassText'));
  PassPage.Add(CustomMessage('PassLabel'), True);
  PassPage.Add(CustomMessage('PassAgain'), True);
  PassPage.Values[0] := ExpandConstant('{param:ADMINPASS|}');
  PassPage.Values[1] := PassPage.Values[0];

  SamplesPage := CreateInputOptionPage(PassPage.ID, CustomMessage('SamplesTitle'), CustomMessage('SamplesSub'),
    CustomMessage('SamplesText'), True, False);
  SamplesPage.Add(CustomMessage('SamplesNo'));
  SamplesPage.Add(CustomMessage('SamplesYes'));
  SamplesPage.SelectedValueIndex := StrToIntDef(ExpandConstant('{param:SAMPLES|0}'), 0);
end;

function ShouldSkipPage(PageID: Integer): Boolean;
begin
  Result := IsUpdate and ((PageID = NasPage.ID) or (PageID = SitePage.ID) or (PageID = KeyPage.ID) or (PageID = PassPage.ID) or (PageID = SamplesPage.ID));
end;

{ \\NAS\папка из двух полей. Второе поле можно вставить целиком: \\NAS\Movies }
function MediaRoot: String;
var Host, Path: String;
begin
  Host := Trim(NasPage.Values[0]);
  Path := Trim(NasPage.Values[1]);
  StringChangeEx(Host, '/', '\', True);
  StringChangeEx(Path, '/', '\', True);
  while (Path <> '') and (Path[Length(Path)] = '\') do Delete(Path, Length(Path), 1);
  if Copy(Path, 1, 2) = '\\' then begin Result := Path; Exit; end;
  while (Host <> '') and (Host[1] = '\') do Delete(Host, 1, 1);
  while (Host <> '') and (Host[Length(Host)] = '\') do Delete(Host, Length(Host), 1);
  while (Path <> '') and (Path[1] = '\') do Delete(Path, 1, 1);
  Result := '\\' + Host + '\' + Path;
end;

function OnlyChars(S, Allowed: String): Boolean;
var I: Integer;
begin
  Result := S <> '';
  for I := 1 to Length(S) do
    if Pos(Lowercase(S[I]), Allowed) = 0 then Result := False;
end;

function HasAny(S, Chars: String): Boolean;
var I, J: Integer;
begin
  Result := False;
  for I := 1 to Length(S) do
    for J := 1 to Length(Chars) do
      if S[I] = Chars[J] then Result := True;
end;

{ Кто-то уже слушает этот порт. У слушающих строк netstat внешний адрес 0.0.0.0:0 или [::]:0 }
function PortBusy(Port: String): Boolean;
var
  Code, I, P: Integer;
  Lines: TArrayOfString;
  Tmp: String;
begin
  Result := False;
  Tmp := ExpandConstant('{tmp}\netstat.txt');
  if not Exec(ExpandConstant('{cmd}'), '/c netstat -an > "' + Tmp + '"', '', SW_HIDE, ewWaitUntilTerminated, Code) then Exit;
  if not LoadStringsFromFile(Tmp, Lines) then Exit;
  for I := 0 to GetArrayLength(Lines) - 1 do begin
    P := Pos(':' + Port + ' ', Lines[I]);
    if (P > 0) and (Pos(':0 ', Copy(Lines[I], P + 1, 1000) + ' ') > 0) then Result := True;
  end;
end;

{ Проверка ответов. Пустая строка — всё в порядке }
function CheckDir: String;
begin
  Result := '';
  if not OnlyChars(WizardDirValue, 'abcdefghijklmnopqrstuvwxyz0123456789 :\._-()') then
    Result := CustomMessage('ErrDirChars')
  else if not IsUpdate and DirExists(AddBackslash(WizardDirValue) + 'data\mysql\mysql') then
    Result := CustomMessage('ErrDirData');
end;

function CheckNas: String;
var Host, Share: String;
begin
  Result := '';
  Share := Copy(MediaRoot, 3, 1000);
  Host := Copy(Share, 1, Pos('\', Share) - 1);
  Share := Copy(Share, Pos('\', Share) + 1, 1000);
  if (Host = '') or HasAny(Host, ' :*?"') then Result := CustomMessage('ErrHost')
  else if (Share = '') or (Share[1] = '\') then Result := CustomMessage('ErrShare')
  else if HasAny(Share, ':*?"<>|') then
    Result := CustomMessage('ErrShareKind');
end;

function CheckSite: String;
var Port: Integer;
begin
  Result := '';
  Port := StrToIntDef(Trim(SitePage.Values[1]), 0);
  if not OnlyChars(Trim(SitePage.Values[0]), 'abcdefghijklmnopqrstuvwxyz0123456789_') or (Length(Trim(SitePage.Values[0])) > 64) or
    (Pos('|' + Lowercase(Trim(SitePage.Values[0])) + '|', '|mysql|sys|test|information_schema|performance_schema|') > 0) then
    Result := CustomMessage('ErrDb')
  else if (Port < 1) or (Port > 65535) or (Port = 33306) then Result := CustomMessage('ErrPort')
  else if PortBusy(IntToStr(Port)) then
    Result := FmtMessage(CustomMessage('ErrPortBusy'), [IntToStr(Port)]);
end;

function CheckPass: String;
begin
  Result := '';
  if PassPage.Values[0] = '' then Result := CustomMessage('ErrPassEmpty')
  else if PassPage.Values[0] <> PassPage.Values[1] then Result := CustomMessage('ErrPassMatch');
end;

function NextButtonClick(CurPageID: Integer): Boolean;
var Err: String;
begin
  Err := '';
  if CurPageID = wpSelectDir then Err := CheckDir
  else if CurPageID = NasPage.ID then Err := CheckNas
  else if CurPageID = SitePage.ID then Err := CheckSite
  else if CurPageID = PassPage.ID then Err := CheckPass;
  Result := Err = '';
  if not Result then SuppressibleMsgBox(Err, mbError, MB_OK, IDOK);
end;

function UpdateReadyMemo(Space, NewLine, MemoUserInfoInfo, MemoDirInfo, MemoTypeInfo, MemoComponentsInfo, MemoGroupInfo, MemoTasksInfo: String): String;
begin
  Result := MemoDirInfo + NewLine + NewLine;
  if IsUpdate then
    Result := Result + FmtMessage(CustomMessage('MemoUpdate'), ['{#Version}'])
  else
    Result := Result + CustomMessage('NasTitle') + ':' + NewLine + Space + MediaRoot + NewLine + NewLine +
      CustomMessage('MemoDb') + NewLine + Space + Trim(SitePage.Values[0]) + NewLine + NewLine +
      CustomMessage('SitePortLabel') + NewLine + Space + Trim(SitePage.Values[1]);
end;

function RunSetup(Mode: String): Integer;
begin
  if not Exec(ExpandConstant('{app}\php\php.exe'),
    ExpandConstant('-n -d extension_dir="{app}\php\ext" -d extension=mbstring -d extension=openssl -d extension=pdo_mysql "{app}\setup\setup.php" ') + Mode + ' ' + ActiveLanguage,
    ExpandConstant('{app}'), SW_HIDE, ewWaitUntilTerminated, Result) then Result := -1;
end;

function PrepareToInstall(var NeedsRestart: Boolean): String;
begin
  Result := CheckDir;
  if (Result = '') and not IsUpdate then begin
    Result := CheckNas;
    if Result = '' then Result := CheckSite;
    if Result = '' then Result := CheckPass;
  end;
  if (Result = '') and FileExists(ExpandConstant('{app}\setup\setup.php')) and FileExists(ExpandConstant('{app}\php\php.exe')) then
    if RunSetup('stop - ""') <> 0 then
      Result := CustomMessage('ErrStop');
end;

function SitePort(Param: String): String;
var S: AnsiString;
begin
  Result := '80';
  if LoadStringFromFile(ExpandConstant('{app}\data\port.txt'), S) then Result := Trim(String(S));
end;

procedure CurStepChanged(CurStep: TSetupStep);
var
  Code: Integer;
  Mode, Err: String;
  Lines: TArrayOfString;
begin
  if CurStep <> ssPostInstall then Exit;
  WizardForm.StatusLabel.Caption := CustomMessage('StVc');
  WizardForm.FilenameLabel.Caption := '';
  { 1638 — уже стоит более новая версия, 3010 — нужна перезагрузка }
  if not Exec(ExpandConstant('{tmp}\vc_redist.x64.exe'), '/install /quiet /norestart', '', SW_HIDE, ewWaitUntilTerminated, Code) then Code := -1;
  Log('vc_redist: ' + IntToStr(Code));

  if IsUpdate then begin
    WizardForm.StatusLabel.Caption := CustomMessage('StUpdate');
    Mode := 'update -';
  end else begin
    WizardForm.StatusLabel.Caption := CustomMessage('StInstall');
    SaveStringsToUTF8File(ExpandConstant('{tmp}\answers.txt'), [
      'root=' + MediaRoot, 'db=' + Trim(SitePage.Values[0]), 'port=' + Trim(SitePage.Values[1]),
      'kpkey=' + Trim(KeyPage.Values[0]), 'admin=' + PassPage.Values[0], 'samples=' + IntToStr(SamplesPage.SelectedValueIndex)], False);
    Mode := 'install "' + ExpandConstant('{tmp}\answers.txt') + '"';
  end;
  Code := RunSetup(Mode + ' "' + ExpandConstant('{tmp}\result.txt') + '"');
  DeleteFile(ExpandConstant('{tmp}\answers.txt'));
  Err := '';
  if LoadStringsFromFile(ExpandConstant('{tmp}\result.txt'), Lines) and (GetArrayLength(Lines) > 0) then Err := Lines[0];
  if Code = 0 then SiteUrl := Err
  else begin
    SetupFailed := True;
    if Err = '' then Err := FmtMessage(CustomMessage('ErrPhp'), [IntToStr(Code)]);
    Log('Ошибка настройки: ' + Err);
    SuppressibleMsgBox(CustomMessage('ErrSetup') + #13#10#13#10 + Err + #13#10#13#10 +
      CustomMessage('LogFile') + ' ' + ExpandConstant('{app}\data\logs\setup.log') + #13#10 + CustomMessage('ErrRetry'), mbError, MB_OK, IDOK);
  end;
end;

procedure CurPageChanged(CurPageID: Integer);
begin
  if CurPageID <> wpFinished then Exit;
  if SetupFailed then begin
    WizardForm.FinishedHeadingLabel.Caption := CustomMessage('FailTitle');
    WizardForm.FinishedLabel.Caption := CustomMessage('ErrRetry') + #13#10#13#10 + CustomMessage('LogFile') + ' ' + ExpandConstant('{app}\data\logs\setup.log');
    WizardForm.RunList.Visible := False;
    if WizardForm.RunList.Items.Count > 0 then WizardForm.RunList.Checked[0] := False;
  end else begin
    WizardForm.FinishedLabel.Caption := CustomMessage('DoneText') + #13#10#13#10 +
      CustomMessage('DoneUrl') + #13#10 + SiteUrl + #13#10#13#10 +
      CustomMessage('DoneIp');
    WizardForm.FinishedLabel.AdjustHeight;
    WizardForm.RunList.Top := WizardForm.FinishedLabel.Top + WizardForm.FinishedLabel.Height + ScaleY(12);
  end;
end;

function GetCustomSetupExitCode: Integer;
begin
  Result := 0;
  if SetupFailed then Result := 10;
end;

var DeleteData: Boolean;

procedure CurUninstallStepChanged(CurUninstallStep: TUninstallStep);
begin
  if CurUninstallStep = usUninstall then begin
    DeleteData := SuppressibleMsgBox(CustomMessage('AskData') + #13#10#13#10 +
      CustomMessage('AskDataText'),
      mbConfirmation, MB_YESNO or MB_DEFBUTTON2, IDNO) = IDYES;
    if RunSetup('remove - ""') <> 0 then
      SuppressibleMsgBox(CustomMessage('ErrRemove'), mbError, MB_OK, IDOK);
  end;
  if (CurUninstallStep = usPostUninstall) and DeleteData then
    DelTree(ExpandConstant('{app}'), True, True, True);
end;
