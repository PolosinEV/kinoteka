# Установщик для Windows

Ставит сайт из `web/` вместе с Apache, PHP и MariaDB. Интернет при установке не нужен. Требования: Windows 10 (1703) или новее, 64 бит.

| Файл | Что делает |
|---|---|
| `kinoteka.iss` | Окна мастера и копирование файлов (Inno Setup 7) |
| `setup.php` | Настройка: `config.php`, база, службы, брандмауэр, обновление, удаление |
| `conf/` | Шаблоны настроек Apache, PHP и MariaDB |
| `lang/` | Переводы: `.isl` — окна мастера, `.php` — настройка |
| `samples/` | Постеры двух вымышленных примеров для каждого языка |
| `test.ps1` | Проверка установки, обновления и удаления на GitHub |
| `build.ps1` | Скачивает компоненты, проверяет контрольные суммы и собирает exe |

## Сборка

1. Установите [Inno Setup 7](https://jrsoftware.org/isdl.php).
2. Положите APK в `web/download/`, если он должен войти в установщик.
3. Выполните `powershell -ExecutionPolicy Bypass -File build.ps1`.

Готовый файл: `output/kinoteka-setup-X.Y.Z.exe`. Номер версии берётся из `web/VERSION`.

## Что где лежит после установки

Папка по умолчанию `C:\Program Files\Kinoteka`:

- `www` — сайт, `www\config.php` — настройки;
- `data\mysql` — база, `data\backups` — копии перед обновлениями;
- `data\logs` — журналы, начинать с `setup.log`;
- `data\port.txt` — порт сайта. Чтобы сменить его, исправьте число и запустите установщик ещё раз.

Службы Windows: `KinotekaWeb` и `KinotekaDB`. База слушает только `127.0.0.1:33306`.

## Тихая установка

```
kinoteka-setup-1.7.0.exe /VERYSILENT /NASHOST=192.168.1.10 /NASPATH=Movies /ADMINPASS=пароль
```

Необязательно: `/DB=kinoteka`, `/PORT=80`, `/KPKEY=ключ`, `/SAMPLES=1`, `/DIR="D:\Kinoteka"`, `/LANG=ru` или `/LANG=en`. Без `/LANG` берётся язык Windows. При обновлении достаточно `/VERYSILENT`. Код возврата 0 — успешно.
