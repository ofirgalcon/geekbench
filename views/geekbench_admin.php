<?php $this->view('partials/head'); ?>
<style>
/* Keep within theme; light structural tweaks only */
.gb-container { max-width: 640px; }
.gb-container table { width: 100%; }
.gb-kpi td:last-child { text-align: right; }
.gb-table th, .gb-table td { vertical-align: middle; }
.gb-table th { white-space: nowrap; }
.gb-table .col-label { width: 26%; }
.gb-table .col-model { width: 36%; }
.gb-table .col-cpu { width: 28%; }
.gb-table .col-score { width: 10%; text-align: right; white-space: nowrap; }
.gb-table .gb-samples { display: block; font-size: 9px; font-weight: normal; line-height: 1.2; }
.gb-json-links td a { word-break: break-all; }
@media (max-width: 992px) {
  .gb-table .col-label { width: 28%; }
  .gb-table .col-model { width: 36%; }
  .gb-table .col-cpu { width: 28%; }
}
</style>

<div class="container">
    <div class="row"><span id="geekbench_pull_all"></span></div>
    <div class="col-lg-6">
        <div id="model-count-loading" class="text-center"><i class="fa fa-spinner fa-spin fa-lg"></i></div>
        <div id="model-count-display" class="hide gb-container">
            <table class="table table-striped table-condensed gb-kpi">
                <tbody>
                    <tr>
                        <th data-i18n="geekbench.mac_models"></th>
                        <td id="mac-model-count">-</td>
                    </tr>
                    <tr>
                        <th data-i18n="geekbench.opencl_models"></th>
                        <td id="opencl-model-count">-</td>
                    </tr>
                    <tr>
                        <th data-i18n="geekbench.metal_models"></th>
                        <td id="metal-model-count">-</td>
                    </tr>
                    <tr>
                        <th data-i18n="geekbench.total_models"></th>
                        <td id="total-model-count">-</td>
                    </tr>
                    <tr>
                        <th data-i18n="geekbench.last_updated"></th>
                        <td id="last-updated-time">-</td>
                    </tr>
                    <tr>
                        <th data-i18n="geekbench.cache_source"></th>
                        <td id="last-cache-source">-</td>
                    </tr>
                </tbody>
            </table>
        </div>
        
        <div id="max-scores-loading" class="text-center"><i class="fa fa-spinner fa-spin fa-lg"></i></div>
        <div id="max-scores-display" class="hide gb-container">
            <h4><i class="fa fa-trophy"></i> <span data-i18n="geekbench.max_scores"></span></h4>
            <table class="table table-striped table-condensed gb-table">
                <colgroup>
                    <col class="col-label">
                    <col class="col-model">
                    <col class="col-cpu">
                    <col class="col-score">
                </colgroup>
                <!-- No thead: keep table consistent with existing theme list groups -->
                <tbody>
                    <tr>
                        <th data-i18n="geekbench.score"></th>
                        <td id="max-score-model">&nbsp;</td>
                        <td id="max-score-cpu">&nbsp;</td>
                        <td id="max-score" class="text-right">-</td>
                    </tr>
                    <tr>
                        <th data-i18n="geekbench.multiscore"></th>
                        <td id="max-multiscore-model">&nbsp;</td>
                        <td id="max-multiscore-cpu">&nbsp;</td>
                        <td id="max-multiscore" class="text-right">-</td>
                    </tr>
                    <tr>
                        <th data-i18n="geekbench.metal_score"></th>
                        <td id="max-metal-model">&nbsp;</td>
                        <td id="max-metal-cpu">&nbsp;</td>
                        <td id="max-metal-score" class="text-right">-</td>
                    </tr>
                    <tr>
                        <th data-i18n="geekbench.opencl_score"></th>
                        <td id="max-opencl-model">&nbsp;</td>
                        <td id="max-opencl-cpu">&nbsp;</td>
                        <td id="max-opencl-score" class="text-right">-</td>
                    </tr>
                    <tr>
                        <th data-i18n="geekbench.ai_score"></th>
                        <td id="max-ai-model">&nbsp;</td>
                        <td id="max-ai-cpu">&nbsp;</td>
                        <td id="max-ai-score" class="text-right">-</td>
                    </tr>
                    <tr class="text-muted">
                        <th data-i18n="geekbench.fallback_metal"></th>
                        <td id="fallback-metal-model">&nbsp;</td>
                        <td class="text-nowrap">&nbsp;</td>
                        <td id="fallback-metal-score" class="text-right">-</td>
                    </tr>
                    <tr class="text-muted">
                        <th data-i18n="geekbench.fallback_opencl"></th>
                        <td id="fallback-opencl-model">&nbsp;</td>
                        <td class="text-nowrap">&nbsp;</td>
                        <td id="fallback-opencl-score" class="text-right">-</td>
                    </tr>
                </tbody>
            </table>
        </div>
        
        <div id="GetAllGeekbench-Progress" class="progress hide">
            <div class="progress-bar progress-bar-success progress-bar-striped active" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" style="width: 0%;"></div>
            <div class="progress-bar-label"><span id="Progress-Bar-Percent"></span></div>
        </div>
        <br id="Progress-Space" class="hide">
        <div id="Geekbench-System-Status"></div>
        <div id="Geekbench-Match-Errors"></div>
    </div>
    <div class="col-lg-6">
        <div class="gb-container gb-json-links">
            <h4><i class="fa fa-link"></i> <span data-i18n="geekbench.json_links"></span></h4>
            <p class="text-muted" data-i18n="geekbench.json_links_help"></p>
            <table class="table table-striped table-condensed gb-table">
                <tbody>
                    <tr>
                        <th>mac-benchmarks.json</th>
                        <td><a href="https://browser.geekbench.com/mac-benchmarks.json" target="_blank" rel="noopener noreferrer">https://browser.geekbench.com/mac-benchmarks.json</a></td>
                    </tr>
                    <tr>
                        <th>metal-benchmarks.json</th>
                        <td><a href="https://browser.geekbench.com/metal-benchmarks.json" target="_blank" rel="noopener noreferrer">https://browser.geekbench.com/metal-benchmarks.json</a></td>
                    </tr>
                    <tr>
                        <th>opencl-benchmarks.json</th>
                        <td><a href="https://browser.geekbench.com/opencl-benchmarks.json" target="_blank" rel="noopener noreferrer">https://browser.geekbench.com/opencl-benchmarks.json</a></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>  <!-- /container -->

<script>
var geekbench_pull_all_running = 0;
    
$(document).on('appReady', function(e, lang) {
    
    // Generate pull all button and header    
    $('#geekbench_pull_all').html('<h3 class="col-lg-6" >&nbsp;&nbsp;<span class="mr-module-icon fa-fw mr-geekbench-icon" aria-hidden="true" style="--mr-module-icon:url(\'' + (typeof appUrl === 'string' ? appUrl : '') + '/local/geekbench_logo_sq.svg\')"></span> '+i18n.t('geekbench.geekbench_admin')+'&nbsp;&nbsp;<button id="GetAllGeekbench" class="btn btn-default btn-sm">'+i18n.t("geekbench.pull_in_all")+'</button>&nbsp;&nbsp;<button id="GetJSONs" class="btn btn-default btn-sm">'+i18n.t("geekbench.get_jsons")+'</button>&nbsp;<i id="JSONProgress" class="hide fa fa-cog fa-spin" aria-hidden="true"></i></h3>');
        
    geekbench_pull_all_running = 0;
    
    // Load model count data
    loadModelCount();
    
    $('#GetJSONs').click(function (e) {
        // Disable button
        $('#GetJSONs').addClass('disabled');
        $('#JSONProgress').removeClass('hide');
        
        // Get new JSONs
        $.post(appUrl + '/module/geekbench/update_cached_jsons', {}, function (get_result) {
            // Show update result
            if(get_result["status"] == 1){
                var sourceText = i18n.t('geekbench.cache_source_' + (get_result.cache_source || 'unknown'));
                if (sourceText.indexOf('geekbench.cache_source_') === 0) {
                    sourceText = get_result.cache_source || i18n.t('geekbench.cache_source_unknown');
                }
            
                $('#Geekbench-System-Status').html("<div class='row' id='JSONResult'><div class='alert alert-success col-md-6 col-md-offset-3' align='center' style='margin-top: 20px;'>"+i18n.t("geekbench.get_jsons_success")+"<br><small>"+i18n.t("geekbench.cache_source")+": "+sourceText+"</small></div></div>");
                $('#GetJSONs').removeClass('disabled');
                $('#JSONProgress').addClass('hide');
                
                // Reload model count after updating JSONs
                loadModelCount();
                
                // Trigger max_scores recalculation
                $.getJSON(appUrl + '/module/geekbench/get_max_scores', function(data) {
                    // Cache the values in localStorage
                    try {
                        localStorage.setItem('geekbenchMaxScores', JSON.stringify(data));
                        localStorage.setItem('geekbenchMaxScoresTimestamp', String(Math.floor(Date.now() / 1000)));
                    } catch (e) {
                        // If localStorage is not available or quota is exceeded, just continue
                    }
                });

            } else {
                $('#Geekbench-System-Status').html("<div class='row' id='JSONResult'><div class='alert alert-danger col-md-4 col-md-offset-4' align='center' style='margin-top: 20px;'>"+i18n.t("geekbench.get_jsons_failed")+"</div></div>");
                $('#GetJSONs').removeClass('disabled');
                $('#JSONProgress').addClass('hide');
            }
        }, 'json')
    })
    
    $('#GetAllGeekbench').click(function (e) {
        // Disable button and unhide progress bar
        $('#GetAllGeekbench').html(i18n.t('geekbench.processing')+'...');
        $('#Progress-Bar-Percent').text('0%');
        $('#GetAllGeekbench-Progress').removeClass('hide');
        $('#Progress-Space').removeClass('hide');
        $('#GetAllGeekbench').addClass('disabled');
        $('#GetJSONs').addClass('disabled');
        $('#JSONResult').addClass('hide');
        $('#Geekbench-Match-Errors').empty();
        geekbench_pull_all_running = 1;

        $.getJSON(appUrl + '/module/geekbench/pull_all_geekbench_data', function (processdata) {
            if (!processdata || !processdata.length) {
                finishGeekbenchPullAll();
                return;
            }
            process_serial_chunks(processdata, 0, 0);
        }).fail(function () {
            finishGeekbenchPullAll();
        });
    });
});

// Function to load model count data
function loadModelCount() {
    // Show loading indicator
    $('#model-count-loading').removeClass('hide');
    $('#model-count-display').addClass('hide');
    $('#max-scores-loading').removeClass('hide');
    $('#max-scores-display').addClass('hide');
    
    // Get model count data
    $.getJSON(appUrl + '/module/geekbench/get_model_count', function (data) {
        // Update the model count display
        $('#mac-model-count').text(data.mac_count);
        $('#opencl-model-count').text(data.opencl_count);
        $('#metal-model-count').text(data.metal_count);
        $('#total-model-count').text(data.total_count);
        
        // Format and display the last updated timestamp
        if (data.last_updated) {
            var lastUpdatedDate = new Date(data.last_updated * 1000);
            $('#last-updated-time').html('<span title="' + lastUpdatedDate.toLocaleString() + '">' + moment(lastUpdatedDate).fromNow() + '</span>');
        } else {
            $('#last-updated-time').text('-');
        }

        var lastSource = data.last_source || 'unknown';
        var sourceLabel = i18n.t('geekbench.cache_source_' + lastSource);
        if (sourceLabel.indexOf('geekbench.cache_source_') === 0) {
            sourceLabel = lastSource;
        }
        $('#last-cache-source').text(sourceLabel);
        
        // Hide loading indicator and show data
        $('#model-count-loading').addClass('hide');
        $('#model-count-display').removeClass('hide');
        
        // Load max scores
        loadMaxScores();
    }).fail(function() {
        // If there's an error, show error message
        $('#model-count-loading').addClass('hide');
        $('#model-count-display').removeClass('hide');
        $('#mac-model-count').text('-');
        $('#opencl-model-count').text('-');
        $('#metal-model-count').text('-');
        $('#total-model-count').text('-');
        $('#last-updated-time').text('-');
        $('#last-cache-source').text('-');
        
        // Load max scores even if model count fails
        loadMaxScores();
    });
}

// Function to load max scores
function loadMaxScores() {
    $.getJSON(appUrl + '/module/geekbench/get_max_scores', function(data) {
        // Update the max scores display
        var formatMaxScore = function(score, samples) {
            var html = (score != null && score !== '') ? String(score) : '-';
            if (samples != null && samples !== '' && Number(samples) > 0) {
                html += ' <span class="text-muted gb-samples">' + samples + ' ' + i18n.t('geekbench.samples').toLowerCase() + '</span>';
            }
            return html;
        };
        $('#max-score').html(formatMaxScore(data.score, data.score_samples));
        $('#max-multiscore').html(formatMaxScore(data.multiscore, data.multiscore_samples));
        $('#max-metal-score').html(formatMaxScore(data.metal_score, data.metal_samples));
        $('#max-opencl-score').html(formatMaxScore(data.opencl_score, data.opencl_samples));
        $('#max-ai-score').html(formatMaxScore(data.ai_score, data.ai_samples));
        $('#fallback-metal-score').html(formatMaxScore(data.fallback_metal_score, data.fallback_metal_samples));
        $('#fallback-opencl-score').html(formatMaxScore(data.fallback_opencl_score, data.fallback_opencl_samples));
        // Display owning model names (with descriptions as titles)
        const shortSpec = function(desc) {
            if (!desc) return '';
            // Handle estimated/placeholder descriptions (e.g., "Estimated Apple M5 (10 CPU cores, 10 GPU cores)")
            // These don't have '@' and already contain the full info
            if (desc.indexOf('@') === -1 && desc.toLowerCase().indexOf('estimated') !== -1) {
                // Extract chip name: remove "Estimated " prefix and everything from "(" onwards
                var chip = desc.replace(/^Estimated\s+/i, '').replace(/\s*\(.*$/, '').trim();
                chip = chip.replace(/^Apple\s+/i, '').trim();
                // Extract core counts
                var cpuMatch = desc.match(/\((\d+)\s*CPU cores/i);
                var gpuMatch = desc.match(/CPU cores,\s*(\d+)\s*GPU cores\)/i);
                var cpu = cpuMatch ? cpuMatch[1] : null;
                var gpu = gpuMatch ? gpuMatch[1] : null;
                var parts = [];
                if (chip) parts.push(chip);
                if (cpu) parts.push(cpu + ' CPU');
                if (gpu) parts.push(gpu + ' GPU');
                return parts.length ? parts.join(', ') : '';
            }
            // Standard format: "Apple M3 Ultra @ 3.0 GHz (32 CPU cores, 80 GPU cores)"
            // Extract chip name before '@', strip leading 'Apple '
            var chip = desc.split('@')[0].trim();
            chip = chip.replace(/^Apple\s+/i, '').trim();
            // Extract core counts
            var cpuMatch = desc.match(/\((\d+)\s*CPU cores/i);
            var gpuMatch = desc.match(/CPU cores,\s*(\d+)\s*GPU cores\)/i);
            var cpu = cpuMatch ? cpuMatch[1] : null;
            var gpu = gpuMatch ? gpuMatch[1] : null;
            var parts = [];
            if (chip) parts.push(chip);
            if (cpu) parts.push(cpu + ' CPU');
            if (gpu) parts.push(gpu + ' GPU');
            return parts.length ? parts.join(', ') : '';
        };
        if (data.score_model) { $('#max-score-model').text(data.score_model).attr('title', data.score_desc || ''); $('#max-score-cpu').text(shortSpec(data.score_desc)); }
        if (data.multiscore_model) { $('#max-multiscore-model').text(data.multiscore_model).attr('title', data.multiscore_desc || ''); $('#max-multiscore-cpu').text(shortSpec(data.multiscore_desc)); }
        if (data.metal_model) { $('#max-metal-model').text(data.metal_model).attr('title', data.metal_desc || ''); $('#max-metal-cpu').text(shortSpec(data.metal_desc)); }
        if (data.opencl_model) { $('#max-opencl-model').text(data.opencl_model).attr('title', data.opencl_desc || ''); $('#max-opencl-cpu').text(shortSpec(data.opencl_desc)); }
        if (data.ai_model) {
            $('#max-ai-model').text(data.ai_model).attr('title', data.ai_desc || '');
            $('#max-ai-cpu').text((data.ai_model || '').replace(/^Apple\s+/i, ''));
        }
        // Fallback global maxima
        if (data.fallback_metal_model) { $('#fallback-metal-model').text(data.fallback_metal_model); }
        if (data.fallback_opencl_model) { $('#fallback-opencl-model').text(data.fallback_opencl_model); }
        
        // Hide loading indicator and show data
        $('#max-scores-loading').addClass('hide');
        $('#max-scores-display').removeClass('hide');
        
        // Cache the values in localStorage
        try {
            localStorage.setItem('geekbenchMaxScores', JSON.stringify(data));
            localStorage.setItem('geekbenchMaxScoresTimestamp', String(Math.floor(Date.now() / 1000)));
        } catch (e) {
            // If localStorage is not available or quota is exceeded, just continue
        }
    }).fail(function() {
        // If there's an error, show error message
        $('#max-scores-loading').addClass('hide');
        $('#max-scores-display').removeClass('hide');
        $('#max-score').text('-');
        $('#max-multiscore').text('-');
        $('#max-metal-score').text('-');
        $('#max-opencl-score').text('-');
        $('#max-ai-score').text('-');
    });
}
    
    
function finishGeekbenchPullAll() {
    $('#GetAllGeekbench').html(i18n.t('geekbench.pull_in_all'));
    $('#GetAllGeekbench').removeClass('disabled');
    $('#GetJSONs').removeClass('disabled');
    geekbench_pull_all_running = 0;
    $("#Progress-Space").fadeOut(1200, function() {
        $('#Progress-Space').addClass('hide');
        var progresselement = document.getElementById('Progress-Space');
        if (progresselement) {
            progresselement.style.display = null;
            progresselement.style.opacity = null;
        }
    });
    $("#GetAllGeekbench-Progress").fadeOut(1200, function() {
        $('#GetAllGeekbench-Progress').addClass('hide');
        var progresselement = document.getElementById('GetAllGeekbench-Progress');
        if (progresselement) {
            progresselement.style.display = null;
            progresselement.style.opacity = null;
        }
        $('.progress-bar').css('width', 0+'%').attr('aria-valuenow', 0);
    });
}

function appendGeekbenchMatchError(status, serial) {
    var line = document.createElement('div');
    line.textContent = (status || 'Error') + ' -- ' + (serial || '');
    $('#Geekbench-Match-Errors').append(line);
}

function updateGeekbenchPullProgress(progressvalue, progressmax) {
    var processpercent = progressmax ? Math.round((progressvalue / progressmax) * 100) : 100;
    $('.progress-bar').css('width', (processpercent+'%')).attr('aria-valuenow', processpercent).attr('aria-valuemax', progressmax);
    $('#Progress-Bar-Percent').text(progressvalue+"/"+progressmax);
}

// Process serials in server-side chunks so JSON is decoded once per request
function process_serial_chunks(processdata, start, progressvalue) {
    var chunkSize = 50;
    var progressmax = processdata.length;
    var chunk = processdata.slice(start, start + chunkSize);

    if (!chunk.length) {
        finishGeekbenchPullAll();
        return;
    }

    $.ajax({
        url: appUrl + '/module/geekbench/pull_all_geekbench_data',
        type: 'POST',
        dataType: 'json',
        data: { serials: JSON.stringify(chunk) },
        timeout: 120000,
        success: function (result) {
            if (!result || !result.status || !result.results || !result.results.length) {
                var msg = (result && result.error) ? result.error : 'Chunk failed';
                for (var i = 0; i < chunk.length; i++) {
                    appendGeekbenchMatchError(msg, chunk[i]);
                }
                progressvalue += chunk.length;
                updateGeekbenchPullProgress(progressvalue, progressmax);
                if (progressvalue >= progressmax) {
                    finishGeekbenchPullAll();
                    return;
                }
                setTimeout(function() {
                    process_serial_chunks(processdata, start + chunkSize, progressvalue);
                }, 0);
                return;
            }
            var items = result.results;
            for (var i = 0; i < items.length; i++) {
                var status = items[i].process_status || '';
                if (status.indexOf('Machine processed') === -1) {
                    appendGeekbenchMatchError(status, items[i].serial);
                }
            }
            progressvalue += chunk.length;
            updateGeekbenchPullProgress(progressvalue, progressmax);
            if (progressvalue >= progressmax) {
                finishGeekbenchPullAll();
                return;
            }
            setTimeout(function() {
                process_serial_chunks(processdata, start + chunkSize, progressvalue);
            }, 0);
        },
        error: function(xhr, textStatus, errorThrown) {
            var msg = textStatus === 'timeout' ? 'Request timeout' : (errorThrown || textStatus);
            for (var i = 0; i < chunk.length; i++) {
                appendGeekbenchMatchError(msg, chunk[i]);
            }
            progressvalue += chunk.length;
            updateGeekbenchPullProgress(progressvalue, progressmax);
            if (progressvalue >= progressmax) {
                finishGeekbenchPullAll();
                return;
            }
            setTimeout(function() {
                process_serial_chunks(processdata, start + chunkSize, progressvalue);
            }, 0);
        }
    });
}


// Warning about leaving page if Geekbench pull all is running
window.onbeforeunload = function() {
    if (geekbench_pull_all_running == 1) {
        return i18n.t('geekbench.leave_page_warning');
    } else {
        return;
    }
};
    
</script>

<?php $this->view('partials/foot'); ?>