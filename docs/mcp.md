# Argoos MCP server

Argoos espone un server [Model Context Protocol](https://modelcontextprotocol.io) che permette a un client LLM (Claude Code, Claude Desktop, ecc.) di interrogare lo stato dei server monitorati.

Tutti i tool sono **read-only** e restituiscono solo l'**ultima lettura** (niente serie storiche).

- Implementazione: pacchetto ufficiale [`laravel/mcp`](https://github.com/laravel/mcp), transport HTTP streamable
- Endpoint: `POST /mcp` (stesso host/porta della dashboard)
- Codice: `server/app/Mcp/` (server in `Servers/ArgoosServer.php`, tool in `Tools/`), route in `server/routes/ai.php`

## Abilitazione

L'endpoint è **disabilitato di default**: finché non viene generato un token risponde sempre `401`.

1. Apri **Settings → MCP Access** nella dashboard.
2. Clicca **Generate token**. Il token (formato `argoos_mcp_…`) viene mostrato **una sola volta**, insieme al comando `claude mcp add` già compilato: copialo subito.
3. I client si autenticano con l'header `Authorization: Bearer <token>`. Rate limit: 60 richieste/minuto per IP, applicato anche alle richieste non autenticate.

Rotazione e revoca, senza deploy né riavvii:

- **Regenerate token**: crea un nuovo token; quello precedente smette di funzionare subito.
- **Revoke**: elimina il token e disabilita l'endpoint MCP.

Nel database viene salvato solo l'hash SHA-256 del token (più le ultime 4 cifre, per riconoscerlo in UI). Le chiavi `mcp.*` sono escluse dall'export delle impostazioni e ignorate in import: dopo un ripristino da backup va generato un nuovo token.

## Sicurezza

- **Esposizione dei dati**: gli URL degli HTTP check sono restituiti senza credenziali (`user:pass@`), query string e fragment. I testi liberi (label, descrizioni, nomi di processi/container/immagini, mount point) sono troncati (200 caratteri, 500 per la descrizione host, 50 per i tag).
- **Prompt injection**: nomi di processi e container arrivano dagli host monitorati: un host compromesso può inserire testo pensato per manipolare l'LLM. I tool sono read-only, ma tienine conto se il client LLM ha accesso anche ad altri tool con effetti collaterali.
- **Dashboard**: il basic auth della dashboard è riapplicato anche alle richieste Livewire (`/livewire/update`), quindi senza credenziali non si può generare un token nemmeno con uno snapshot di componente valido.

> Chiunque abbia accesso alla dashboard può generare un token MCP. Esponi `/mcp` solo su HTTPS se il server è raggiungibile da Internet: il token dà accesso in lettura a tutti gli host.

## Collegare un client

**Claude Code**

```bash
claude mcp add --transport http argoos https://argoos.example.com/mcp \
  --header "Authorization: Bearer <token>"
```

**Claude Desktop / altri client** (`mcpServers` in JSON):

```json
{
  "mcpServers": {
    "argoos": {
      "type": "http",
      "url": "https://argoos.example.com/mcp",
      "headers": { "Authorization": "Bearer <token>" }
    }
  }
}
```

Test rapido con curl:

```bash
curl -s -X POST http://localhost:8080/mcp \
  -H "Authorization: Bearer $ARGOOS_MCP_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

Oppure con l'inspector del pacchetto: `php artisan mcp:inspector mcp`.

## Tool

Dove richiesto, il parametro `host` accetta l'**id numerico** o la **label esatta** dell'host (come restituiti da `list-hosts`).

| Tool | Parametri | Restituisce |
|---|---|---|
| `list-hosts` | `tag?`, `status?` (`online`/`offline`) | Elenco host: id, label, ip, descrizione, tag, online, last_seen_at, CPU %, RAM %, disco % aggregato |
| `get-host-metrics` | `host` | Ultima metrica: CPU, RAM (byte e %), load average 1/5/15, disk read/write, net rx/tx (delta rispetto alla raccolta precedente), uptime |
| `get-disk-partitions` | `host` | Per mount point: total, used, free (byte), used % |
| `get-top-processes` | `host`, `sort_by?` (`mem_rss`/`cpu_percent`), `limit?` (1–50, default 10) | pid, nome, RSS, CPU % |
| `get-containers` | `host` | Container Docker: nome, immagine, CPU %, memoria usata/limite/% |
| `get-active-alerts` | `host?` | Alert non risolti (metrica, condizione, picco, triggered_at) e HTTP check attivi attualmente down |

Unità: byte, percentuali 0–100, timestamp ISO 8601. Un host è "online" se ha inviato metriche negli ultimi 3 minuti.

## Aggiungere un tool

1. Crea una classe in `server/app/Mcp/Tools/` che estende `HostTool` (per tool su un singolo host: fornisce `hostSchema()`, `resolveHost()`, `hostSummary()`) o `Laravel\Mcp\Server\Tool`.
2. Annotala con `#[IsReadOnly]` e `#[Description(...)]`; il nome del tool è il kebab-case del nome della classe.
3. Registrala in `ArgoosServer::$tools`.
4. Aggiungi un test in `server/tests/Feature/Mcp/` usando `ArgoosServer::tool(MyTool::class, [...])`.
