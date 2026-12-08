# Ban Checker PHP Script

![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?style=flat-square&logo=php&logoColor=white)
![Node.js](https://img.shields.io/badge/Node.js-14%2B-339933?style=flat-square&logo=node.js&logoColor=white)
![Platform](https://img.shields.io/badge/platform-linux%20%7C%20windows-lightgrey?style=flat-square)
![License](https://img.shields.io/badge/license-proprietary-red?style=flat-square)
![Third-party](https://img.shields.io/badge/third--party-MIT%20%7C%20Apache--2.0-blue?style=flat-square)

WhatsApp phone number ban status lookup service. It sends direct requests
to the `/v2/exist` registration endpoint and the ban-appeal status endpoint
and returns whether a number is banned as JSON.

> [!WARNING]
> **Unofficial project.** Not affiliated with Meta Platforms, Inc. or
> WhatsApp LLC in any way. It uses internal, undocumented endpoints; such
> use may violate the WhatsApp Terms of Service. For educational and
> personal research purposes only — all usage risk belongs to the user.

## Contents

- [Architecture](#architecture)
- [Requirements](#requirements)
- [Installation](#installation)
- [Project structure](#project-structure)
- [Technologies](#technologies)
- [Third-party components](#third-party-components)
- [Disclaimer of warranty](#disclaimer-of-warranty)

## Architecture

```mermaid
flowchart LR
    C[Client] -->|GET /api.php?number?| A[api.php]
    A -->|country resolution| G[geography + dictionaries]
    A -->|digits| E[engine.js]
    E -->|X25519 → ECDH → AES-256-GCM| W[(v.whatsapp.net /v2/exist)]
    W -->|wa_response| E
    E -->|ban-appeal status| Q[(graph.whatsapp.com/graphql)]
    Q --> E
    E --> A
    A -->|result chain| J[JSON response]
    E -.->|raw log| L[(storage/logs/whatsapp.log)]
    H[history.php] -.->|parse| L
```

## Requirements

| Runtime | Version | Notes |
|---|---|---|
| PHP | 7.4+ | core only — `mbstring`/`curl` not needed |
| Node.js | 14+ | core modules only: `https`, `crypto`, `zlib` |

## Installation

### 1. Get the repository

```bash
git clone https://github.com/alpin1zz/whatsapp-banchecker-script
cd whatsapp-banchecker-script
```

### 2. Install the runtimes

**Linux (Ubuntu/Debian):**

```bash
sudo apt update
sudo apt install -y php-cli nodejs
php -v        # must be 7.4+
node -v       # must be 14+
```

**Windows:**

- PHP: [windows.php.net](https://windows.php.net/download/) → extract the zip, add `php.exe` to PATH
- Node.js: [nodejs.org](https://nodejs.org/) installer

> `php-mbstring`, `curl`, Composer and `pip` are **not required** — only
> the PHP core and Node core modules are used.

### 3. Storage permissions

The engine writes to `storage/logs/whatsapp.log` on every query and
truncates it afterwards; the folder must be writable:

```bash
chmod -R 755 storage
touch storage/logs/whatsapp.log
```

### 4. Start the server

**Built-in PHP server (development):**

```bash
php -S 0.0.0.0:8080
```

**With Apache (LAMPP/XAMPP):**

```bash
# copy the folder to the web root
cp -r whatsapp-banchecker-script /opt/lampp/htdocs/
# http://localhost/whatsapp-banchecker-script/api.php
```

### 5. Verify

```bash
curl "http://localhost:8080/api.php?number?=+15550000000"
```

If you get a JSON response, the installation is complete. If the server
does not respond:

- check `php -v` and `node -v` versions
- check `storage/` permissions
- if you use Apache, make sure `mod_php` is enabled

| Endpoint | Description |
|---|---|
| `GET /api.php?number?=+15550000000` | ban lookup |
| `GET /history.php` | query history (JSON) |

## Project structure

```
whatsapp-banchecker-script/
├── api.php                    # ban lookup API
├── history.php                # query history (JSON)
├── relay.php                  # ENC relay test tool
├── includes/
│   ├── dictionaries.php       # enum dictionaries + result builder
│   ├── geography.php          # country/prefix resolver
│   ├── geography_data.php     # embedded metadata (245 regions)
│   └── history.php            # engine log parser
├── engine/
│   ├── engine.js              # WhatsApp /v2/exist + GraphQL engine
│   └── vendor/
│       ├── curve25519.js      # X25519 + XEdDSA
│       └── LICENSE            # MIT
├── storage/logs/whatsapp.log  # engine raw log channel
└── README.md
```

## Technologies

![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)
![Node.js](https://img.shields.io/badge/Node.js-14%2B-339933?style=for-the-badge&logo=node.js&logoColor=white)
![JSON](https://img.shields.io/badge/Data-JSON-000000?style=for-the-badge&logo=json&logoColor=white)
![Crypto](https://img.shields.io/badge/Crypto-AES--256--GCM-red?style=for-the-badge&logo=lock&logoColor=white)

| Layer | Technology | Role |
|---|---|---|
| API | **PHP 7.4+** | endpoints, dictionaries, country resolution, log parsing |
| Engine | **Node.js 14+** | WhatsApp registration protocol (X25519 → ECDH → AES-256-GCM → `POST /v2/exist`) |
| Data | **Embedded metadata** | 245 regions; libphonenumber-derived, no external service calls |

## Third-party components

| Component | License | Location |
|---|---|---|
| curve25519-js | MIT | `engine/vendor/` |
| libphonenumber-derived metadata | Apache-2.0 | `includes/geography_data.php` |

No open-source license is applied to our own code; all rights reserved.

## Disclaimer of warranty

> [!CAUTION]
> This software is provided "as is", without warranty of any kind. Any
> outcome resulting from requests made to the Meta/WhatsApp infrastructure
> is the sole responsibility of the user.
