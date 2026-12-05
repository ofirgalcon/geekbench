# Geekbench `data/` files

JSON in this folder is used to match Macs to Geekbench scores. **CPU/GPU scores will not appear until the three official Browser dumps are installed** (see below).

## Shipped with this module

| File | Purpose |
| --- | --- |
| `geekbench_placeholder_mac_devices.json` | Extra Mac configs not yet on Geekbench’s Mac chart (new chip/core counts). Safe to keep; remove a row once that config appears in `mac-benchmarks.json`. |
| `geekbench_ai_neural_engine.json` | Geekbench AI Core ML Neural Engine **Quantized** averages by Apple chip. Optional; used for AI scores. |

These two are **derived summaries**, not a copy of Geekbench Browser dumps.

## Required — download yourself (not redistributed)

Primate Labs claims ownership of Geekbench Browser benchmark data. This module does **not** ship those dumps. Save the three files yourself:

| Save as (exact name) | Open in a browser |
| --- | --- |
| `mac-benchmarks.json` | https://browser.geekbench.com/mac-benchmarks.json |
| `metal-benchmarks.json` | https://browser.geekbench.com/metal-benchmarks.json |
| `opencl-benchmarks.json` | https://browser.geekbench.com/opencl-benchmarks.json |

### Why a browser is required

`browser.geekbench.com` uses a **Cloudflare JavaScript challenge**. `curl`, PHP `file_get_contents`, and **Admin → Geekbench → Refresh Cached JSON Files** (when it tries the live URLs) usually get an HTML “Just a moment…” page instead of JSON. That fails validation.

### Download steps

1. Open **each** URL above in **Safari or Chrome**.
2. If Cloudflare asks, complete the check and wait until the page shows JSON.
3. Confirm the body starts with `{"devices": [` — not HTML or a challenge page.
4. Save with the **exact** filename from the table (`File → Save Page As…`, or paste the JSON into a file). Do **not** leave `.html` or `.txt` on the name.
5. Put all three files in this module’s `data/` directory (next to this README).

### Where to put the files on the server

Use the `data/` folder for **this** install of the module:

| How you installed the module | Path |
| --- | --- |
| Composer (`ofirgalcon/geekbench`) | `vendor/ofirgalcon/geekbench/data/` |
| Local copy | `local/modules/geekbench/data/` |

Then:

1. Ensure the web server user can **read** the three files.
2. In MunkiReport: **Admin → Geekbench → Refresh Cached JSON Files**.  
   Cache Data Source should show **Local fallback files** (not Failed).
3. **Update Clients** (or wait for check-ins) so machines get scores.

### Refresh later

Re-download the three URLs in a browser when you want newer models/scores, replace the files in `data/`, then run **Refresh Cached JSON Files** again.

### Quick check

```bash
# Good: starts with {"devices":
head -c 20 mac-benchmarks.json

# Bad: HTML challenge
head -c 80 mac-benchmarks.json
```
