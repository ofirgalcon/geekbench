Geekbench module
==========

Reports Geekbench CPU and GPU scores for Macs by matching machine and GPU inventory against Geekbench Browser benchmark lists. On Apple silicon it also matches a local Geekbench AI Neural Engine (Quantized) average by chip. An AI chip match on its own does not create a client result — a Mac benchmark match is required before any scores, including AI, are stored for that Mac.

The client script uploads GPU info on each check-in. The server rematches when scores are missing, older than a week, or the GPU model changed; otherwise it skips the heavy match. Opening the Geekbench tab (or Pull Geekbench Scores) also rematches if empty/stale once machine inventory exists. The server does **not** run Geekbench on the Mac. It matches the Mac against JSON device lists, then stores the scores.

> **Benchmark data: remote fetch with local fallback in `data/`.** On refresh the server tries the Geekbench Browser JSON URLs first and falls back to local snapshots for any file it cannot fetch. The Mac and OpenCL files are enough for a successful refresh; Metal is used when available. Installing all three local snapshots is recommended when the server cannot reach Geekbench Browser, but they are not all mandatory.
>
> `browser.geekbench.com` is behind Cloudflare, so use a real browser to save any local files you need, then **Admin → Geekbench → Refresh Cached JSON Files** and note which source it reports (Geekbench API, Local fallback files, or mixed).
>
> Step-by-step (URLs, filenames, Cloudflare, install paths): see **[`data/README.md`](data/README.md)**.

### What this repo ships in `data/`

| File | Shipped? |
| --- | --- |
| `geekbench_placeholder_mac_devices.json` | Yes — extra Mac configs not yet on the official Mac chart |
| `geekbench_ai_neural_engine.json` | Yes — AI Neural Engine Quantized averages by chip |
| `mac-benchmarks.json` | **No** — download yourself ([Browser](https://browser.geekbench.com/mac-benchmarks.json)) |
| `metal-benchmarks.json` | **No** — download yourself ([Browser](https://browser.geekbench.com/metal-benchmarks.json)) |
| `opencl-benchmarks.json` | **No** — download yourself ([Browser](https://browser.geekbench.com/opencl-benchmarks.json)) |

Official Browser dumps are Primate Labs’ benchmark data and are **not** redistributed here. After you place local files in `data/` (if you are using them), open **Admin → Geekbench → Refresh Cached JSON Files** — the admin page reports the source actually used (Geekbench API, Local fallback files, or mixed). A fresh cache does not by itself change stored scores; use **Update Clients** (below) to rematch.

Cache refresh vs score matching:

- **Refresh Cached JSON Files** downloads/validates benchmark data on the server. It does not by itself change stored scores.
- **Update Clients** rematches stored inventory for Macs in the current machine-group scope.
- **Pull Geekbench Scores** on a client tab forces a rematch for that one Mac.

Opening the tab or waiting for check-in rematches only when a score is missing or stale or the GPU changed (see intro). If scores stay blank after a refresh, check that `machine` and `gpu` inventory exists for the Mac, then use Update Clients or Pull Geekbench Scores.

Placeholder rows can be removed once the same chip + CPU/GPU cores appear in `mac-benchmarks.json`. AI scores match by chip name only.

Installation
---

Install into `local/modules/geekbench`, or with Composer as **`ofirgalcon/geekbench`** — stock MunkiReport 5 does not scan `vendor/ofirgalcon` by default, so copy/link the package into `local/modules/geekbench` or add its vendor path to `MODULE_SEARCH_PATHS`. Add `geekbench` to `MODULES` in `.env` and run `php please migrate`. Rebuild and redistribute the client package — the installer deploys only the Geekbench collector; machine and GPU inventory come from the existing `machine` and `gpu` modules, and blank scores often mean that inventory is missing.

Then ensure benchmark data is available (see above): either let the server fetch the Geekbench Browser JSON remotely, or install the local snapshots in `data/` (paths in [`data/README.md`](data/README.md)) for servers that cannot reach Geekbench Browser.

Table Schema
---
* id - Unique ID
* serial_number - Machine's serial number
* score - int - Single CPU score
* multiscore - int - Multi CPU score
* model_name - string - Geekbench's model name
* description - string - Geekbench's CPU name
* samples - int - Number of samples in Geekbench
* cuda_score - bigint - Legacy column — CUDA matching is currently disabled in the model, so do not rely on this for NVIDIA scores
* cuda_samples - bigint - Legacy column (see cuda_score)
* opencl_score - bigint - Score for OpenCL
* opencl_samples - bigint - How many samples are in Geekbench
* metal_score - bigint - Score for Metal
* metal_samples - bigint - How many samples are in Geekbench
* ai_score - bigint - Geekbench AI Neural Engine Quantized score (Apple silicon)
* ai_samples - int - Sample count for the AI average
* gpu_name - string - Name of the GPU that is matched
* last_run - bigint - Timestamp of when scores were last processed for machine
* gpu_cores - int - Number of GPU cores

Updates
---
1. Added `gpu_cores` field to store the number of GPU cores for better matching of Apple Silicon devices
2. Improved Apple M1/M2 processor detection and matching
3. Fixed a known JSON error with Apple M1 Pro description (corrected GPU core count)
4. Enhanced name mapping for newer Mac models
5. Improved matching algorithm to better handle Apple Silicon Macs
6. Added fallback matching with clear indication when using approximate matches
7. Better handling of Metal vs OpenCL scores for different GPU types
8. Local JSON snapshots in `data/` used when Geekbench Browser cannot be fetched (Cloudflare); remote fetch is tried first (see above).
9. Optional placeholder Mac rows (`geekbench_placeholder_mac_devices.json`) appended after the official Mac list. Matching and max/bar lookup use Mac JSON first, then placeholders, then Metal/OpenCL JSON.
10. Admin page shows cache data source (Geekbench API vs local files) and score widgets / report
11. UI labels use Geekbench 7
12. Geekbench AI Neural Engine Quantized (`ai_score`) from `geekbench_ai_neural_engine.json`, shown on the client tab, listing, detail widget, and admin max scores
