# File Uploader

一个可打包为单文件程序的跨平台定时文件上传工具。

主要能力：

- 使用 Symfony Console 7.4 定义命令、选项、帮助和标准退出码。
- Linux 使用 `crontab` 定时运行。
- Windows 使用任务计划程序 `schtasks` 定时运行。
- 根据文件名中的 `年月日时`（`YmdH`）按小时窗口查找文件。
- 使用 SQLite 记录文件指纹、上传状态、重试次数和 HTTP 响应。
- 使用 HTTP `multipart/form-data` 上传文件。
- 使用进程锁防止定时任务重叠执行。

## 文件命名

默认文件名必须以十位时间开头：

```text
2026061012.zip
2026061012-report.csv
```

也支持带分钟和英文月份的格式：

```text
15-35-19-January-2021.zip
```

该名称表示 `2021-01-19 15:35`，文件中的分钟会保留在上传的
`file_timestamp` 中。

也可以通过 `filename_prefix` 支持固定前缀：

```json
{
    "filename_prefix": "camera-"
}
```

此时会查找：

```text
camera-2026061012.mp4
```

如需按分钟上传，将 `watch.timestamp_mode` 设置为 `minute`，文件名使用十二位
时间：

```text
202606101235.zip
```

该名称表示 `2026-06-10 12:35`。文件会在 `12:35` 加上
`upload_delay_minutes` 后进入上传，不需要等待 12 点这一小时结束。默认的
`hour` 模式仍按十位 `YmdH` 文件名和小时结束时间处理。

扫描器不会遍历并处理全部历史文件。它根据 SQLite 中的上次扫描时间生成小时
前缀，例如 `2026061010*`、`2026061011*`，以及对应的
`10-??-10-June-2026*`、`11-??-10-June-2026*` 模式，只查询配置窗口中的文件。

### 不含时间的文件名

条码、流水号等文件名不含时间时（例如
`380GLD19855P0B02502632001125.LOG`），使用文件修改时间判断是否可以上传：

```json
{
    "watch": {
        "directory": "./files",
        "date_subdirectory_format": "",
        "filename_prefix": "",
        "filename_suffix_glob": "*.LOG",
        "timestamp_mode": "modified",
        "upload_delay_minutes": 1,
        "minimum_file_age_seconds": 60
    },
    "state": {
        "database": "./data/uploads.sqlite",
        "lock": "./data/uploader.lock",
        "uploaded_directory": "./uploaded"
    }
}
```

`modified` 模式把监控目录当作待处理队列。上传成功后，文件会移到
`uploaded_directory/YYYY/MM/DD/原文件名`，因此下一轮不会再扫描它；SQLite
中的 `(path, size, modified_at)` 唯一记录仍用于防止归档失败或进程异常时重复
上传。按日期分目录也避免单个归档目录积累过多文件。

`"date_subdirectory_format": "Y/m/d",`  表示根据按日期子目录读取功能

## 开始使用

```bash
composer install
php bin/app init
mkdir files
```

Symfony Console 提供统一的命令帮助：

```bash
php bin/app list
php bin/app run --help
php bin/app status --help
```

编辑生成的 `uploader.json`：

```json
{
    "watch": {
        "directory": "./files",
        "date_subdirectory_format": "",
        "filename_prefix": "",
        "filename_suffix_glob": "*",
        "timezone": "Asia/Shanghai",
        "timestamp_mode": "hour",
        "initial_lookback_hours": 24,
        "overlap_hours": 2,
        "max_backfill_hours": 168,
        "upload_delay_minutes": 10,
        "minimum_file_age_seconds": 60
    },
    "state": {
        "database": "./data/uploads.sqlite",
        "lock": "./data/uploader.lock",
        "uploaded_directory": ""
    },
    "http": {
        "url": "https://example.com/api/upload",
        "file_field": "file",
        "headers": {
            "Authorization": "Bearer replace-me"
        },
        "fields": {
            "source": "machine-01"
        },
        "connect_timeout_seconds": 10,
        "timeout_seconds": 120,
        "success_status_codes": [200, 201, 204]
    },
    "retry": {
        "max_attempts": 5,
        "delay_seconds": 300
    }
}
```

先执行模拟扫描：

```bash
php bin/app run --config=uploader.json --dry-run
```

正式上传：

```bash
php bin/app run --config=uploader.json
php bin/app status --config=uploader.json
```

## 时间窗口

- `directory`：监控根目录。相对路径以配置文件所在目录为基准。
- `date_subdirectory_format`：可选的 PHP 日期格式。设置为 `Y/m/d` 后会按
  配置时区扫描 `directory/YYYY/MM/DD`；小时和分钟模式会根据回查窗口扫描对应
  日期，`modified` 模式也会覆盖窗口涉及的日期目录。使用 `/` 可同时兼容
  Windows 和 Linux。留空时保持直接扫描 `directory`。
- `initial_lookback_hours`：数据库为空时向前扫描多少小时。
- `timestamp_mode`：`hour` 保持按小时结束后上传；`minute` 将
  `YYYYMMDDHHmm` 文件名解析到分钟，并在该分钟加
  `upload_delay_minutes` 后上传；`modified` 支持不含时间的任意文件名，并以文件
  修改时间为准。
- `overlap_hours`：每次从上次扫描时间向前重叠，避免边界遗漏。
- `max_backfill_hours`：程序长期停机后最多回查多少小时。
- `upload_delay_minutes`：`hour` 模式从小时结束后计时，`minute` 模式从文件名
  表示的分钟开始计时。
- `minimum_file_age_seconds`：文件最后修改后至少等待多久，避免上传写入中的文件。
- `state.uploaded_directory`：非空时，上传成功的文件按 `YYYY/MM/DD` 移出监控
  目录。大量文件场景建议与 `modified` 模式一起启用。

例如当前时间为 `13:15`，`upload_delay_minutes` 为 `10`，则最新处理
`12` 点命名的文件。

## 定时任务

预览将要安装的任务：

```bash
php bin/app schedule:show --config=uploader.json --interval=5
```

安装：

```bash
php bin/app schedule:install --config=uploader.json --interval=5
```

卸载：

```bash
php bin/app schedule:remove
```

Linux 会更新当前用户的 `crontab`。Windows 会创建名为
`StaticPHPFileUploader` 的任务计划。间隔可设置为 1 到 59 分钟。
Windows 下请在 PowerShell 中运行 `schedule:install`；`schedule:show`
显示的也是可直接粘贴到 PowerShell 的预览命令。

## HTTP 请求

上传使用 `multipart/form-data`，包含：

- 配置的文件字段，默认名为 `file`
- `file_timestamp`
- `file_size`
- `http.fields` 中配置的固定字段

只有 `success_status_codes` 中的 HTTP 状态码会被视为上传成功。

## 构建

测试使用 Pest 3：

```bash
composer test
composer test:unit
composer test:feature
```

代码格式使用 Laravel Pint：

```bash
composer format
composer lint
```

PHAR：

```bash
make test
make phar
./build/app.phar help
```

PHAR 构建时会生成生产模式 Composer 自动加载文件，并只打包
`composer.lock` 中的生产包。Pest、PHPUnit 等 `require-dev` 依赖不会进入发布包，
构建过程也不需要重新下载依赖。

当前平台的独立程序：

```bash
make runtime
make executable
./build/app help
```

`craft.yml` 当前包含 `openssl`、`pdo_sqlite`、`sqlite3`、`filter`、
`sockets`、`fileinfo`、`mbstring`、`iconv`、`phar` 和 `zlib`。

## 代码结构

```text
src/Command/          Symfony Console 命令
src/Config/           JSON 配置读取与校验
src/Scanner/          按小时文件名前缀扫描
src/Repository/       SQLite 上传状态
src/Upload/           HTTP 上传流程
src/Scheduler/        crontab 与 Windows 任务计划
src/Infrastructure/   进程锁等基础设施
```

Windows `.exe` 需要在 Windows 主机或 Windows CI Runner 上构建。

## 使用 GitHub Actions 构建 Windows EXE

项目包含 `.github/workflows/build-windows.yml`。

1. 将项目推送到 GitHub。
2. 打开仓库的 `Actions` 页面。
3. 选择 `Build Windows EXE`。
4. 点击 `Run workflow`。
5. 构建完成后，在运行详情底部下载
   `file-uploader-windows-x64` Artifact。

Artifact 包含：

```text
file-uploader.exe
uploader.example.json
SHA256SUMS.txt
```

也可以通过推送 Git Tag 自动触发：

```bash
git tag v1.1.0
git push origin v1.1.0
```

Workflow 使用 `windows-2022` 和 Visual Studio 2022 编译 Windows x64
PHP Micro Runtime，然后把生产 PHAR 合并为 `file-uploader.exe`。
