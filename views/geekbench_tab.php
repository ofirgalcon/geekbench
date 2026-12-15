<div id="lister" style="font-size: large; float: right;">
    <a href="/show/listing/geekbench/geekbench" title="List">
        <i class="btn btn-default tab-btn fa fa-list-alt"></i>
    </a>
</div>
<div id="report_btn" style="font-size: large; float: right;">
    <a href="/show/report/geekbench/geekbench" title="Report">
        <i class="btn btn-default tab-btn fa fa-bar-chart-o"></i>
    </a>
</div>
<h2>
    <?php
$geekbench_mask = '/local/geekbench_logo_sq.svg';
$geekbench_svg = (defined('PUBLIC_ROOT') ? PUBLIC_ROOT : '') . ltrim($geekbench_mask, '/');
if (function_exists('module_icon_html') && $geekbench_svg !== '' && is_readable($geekbench_svg)) {
    echo module_icon_html('mr-geekbench-icon', $geekbench_mask) . ' ';
}
?><span data-i18n="geekbench.tab_title"></span>
    <a id="geekbench-recheck" data-i18n="geekbench.recheck" class="btn btn-default btn-xs" href="#"></a>
</h2>

<div id="geekbench-msg" data-i18n="listing.loading" class="col-lg-12 text-center"></div>
<div id="geekbench-view" class="row hide">
    <div class="col-md-5">
        <table class="table table-striped">
            <tbody>
                <tr>
                    <th data-i18n="geekbench.geekbench_name"></th>
                    <td id="geekbench-model_name"></td>
                </tr>
                <tr>
                    <th data-i18n="geekbench.geekbench_desc"></th>
                    <td id="geekbench-description"></td>
                </tr>
                <tr>
                    <th data-i18n="geekbench.score"></th>
                    <td id="geekbench-score"></td>
                </tr>
                <tr>
                    <th data-i18n="geekbench.multiscore"></th>
                    <td id="geekbench-multiscore"></td>
                </tr>
                <tr>
                    <th data-i18n="geekbench.samples"></th>
                    <td id="geekbench-samples"></td>
                </tr>
                <tr>
                    <th data-i18n="geekbench.gpu_name"></th>
                    <td id="geekbench-gpu_name"></td>
                </tr>
                <tr>
                    <th data-i18n="geekbench.metal_score"></th>
                    <td id="geekbench-metal_score"></td>
                </tr>
                <tr>
                    <th data-i18n="geekbench.opencl_score"></th>
                    <td id="geekbench-opencl_score"></td>
                </tr>
                <tr>
                    <th data-i18n="geekbench.ai_score" data-toggle="tooltip" data-placement="top" title=""></th>
                    <td id="geekbench-ai_score"></td>
                </tr>
                <tr>
                    <th data-i18n="geekbench.last_run"></th>
                    <td id="geekbench-last_run"></td>
                </tr>
            </tbody>
        </table>
        <div id="geekbench-alt-model-notice" class="small text-muted hide" style="text-align: left;margin-left: 4px;">*Not official Geekbench data for this exact configuration (similar model match and/or estimated placeholder until published benchmarks exist).</div>
    </div>
</div>

<script>
if (typeof geekbenchCleanCpuDescription !== 'function') {
    window.geekbenchCleanCpuDescription = function(description) {
        if (description == null || description === '') {
            return description;
        }
        var s = String(description);
        var estimated = false;
        if (/^Estimated\s+/i.test(s)) {
            estimated = true;
            s = s.replace(/^Estimated\s+/i, '');
        }
        s = s.replace(/\(TM\)2/ig, ' 2');
        s = s.replace(/\((?:R|TM|C)\)/ig, '');
        s = s.replace(/\s+CPU\s*(?=@)/ig, ' ');
        s = s.replace(/\s+CPU\s*$/ig, '');
        var atCount = (s.match(/@/g) || []).length;
        if (atCount > 1) {
            var parts = s.split('@');
            s = parts[0].trim() + ' @ ' + parts[parts.length - 1].trim();
        } else {
            s = s.replace(/\s*@\s*/g, ' @ ');
        }
        s = s.replace(/\s+/g, ' ').trim();
        return estimated ? ('Estimated ' + s) : s;
    };
}
$(document).on('appReady', function(e, lang) {
    if (window.geekbenchTabInitialized) {
        return;
    }
    window.geekbenchTabInitialized = true;

    var $geekbenchMsg = $('#geekbench-msg');
    var $geekbenchView = $('#geekbench-view');
    var $modelName = $('#geekbench-model_name');
    var $description = $('#geekbench-description');
    var $samples = $('#geekbench-samples');
    var $gpuName = $('#geekbench-gpu_name');
    var $lastRun = $('#geekbench-last_run');

    var scoreData = [
        { id: "geekbench-score", field: "score", divisor: 1000, barClass: "progress-bar-info1" },
        { id: "geekbench-multiscore", field: "multiscore", divisor: 10000, barClass: "progress-bar-info2" },
        { id: "geekbench-metal_score", field: "metal_score", divisor: 100000, barClass: "progress-bar-info3" },
        { id: "geekbench-opencl_score", field: "opencl_score", divisor: 100000, barClass: "progress-bar-info4" },
        { id: "geekbench-ai_score", field: "ai_score", divisor: 100000, barClass: "progress-bar-info5" }
    ];

    var isFetchingTabScores = false;

    if (typeof geekbenchMaxScores !== 'undefined') {
        updateDivisorsAndFetchData(geekbenchMaxScores);
    } else {
        var cachedScores = null;
        var cacheTimestamp = 0;

        try {
            cachedScores = JSON.parse(localStorage.getItem('geekbenchMaxScores'));
            cacheTimestamp = parseInt(localStorage.getItem('geekbenchMaxScoresTimestamp') || '0', 10);
        } catch (e) {
            cachedScores = null;
        }

        var currentTime = Math.floor(Date.now() / 1000);
        var cacheAge = currentTime - cacheTimestamp;
        var cacheVersion = cachedScores && parseInt(cachedScores.max_scores_version, 10) || 0;
        var cacheValid = cachedScores && cacheAge < 86400 && cacheVersion >= 7;

        if (cacheValid) {
            updateDivisorsAndFetchData(cachedScores);
        } else if (!isFetchingTabScores && (typeof isFetchingGeekbenchScores === 'undefined' || !isFetchingGeekbenchScores)) {
            isFetchingTabScores = true;

            $.getJSON(appUrl + '/module/geekbench/get_max_scores', function(maxScores) {
                try {
                    localStorage.setItem('geekbenchMaxScores', JSON.stringify(maxScores));
                    localStorage.setItem('geekbenchMaxScoresTimestamp', String(Math.floor(Date.now() / 1000)));
                } catch (e) {}

                isFetchingTabScores = false;
                updateDivisorsAndFetchData(maxScores);
            }).fail(function() {
                isFetchingTabScores = false;
                fetchMachineData();
            });
        } else {
            fetchMachineData();
        }
    }

    function updateDivisorsAndFetchData(maxScores) {
        for (var i = 0; i < scoreData.length; i++) {
            if (maxScores[scoreData[i].field] && maxScores[scoreData[i].field] > 0) {
                scoreData[i].divisor = maxScores[scoreData[i].field];
            }
        }
        fetchMachineData();
    }

    function applyGeekbenchTabData(data) {
        if (!data || !data.score) {
            $geekbenchMsg.text(i18n.t('no_data'));
            $geekbenchView.addClass('hide');
            return;
        }

        $geekbenchMsg.text('');
        $geekbenchView.removeClass('hide');

        $modelName.text(data.model_name);
        $description.text(geekbenchCleanCpuDescription(data.description));
        $samples.text(data.samples);
        $gpuName.text(data.gpu_name);

        var lastRun = data.last_run;
        if (lastRun) {
            var formattedDate = String(lastRun).indexOf('-') === -1
                ? moment(new Date(lastRun * 1000)).fromNow()
                : moment(lastRun).fromNow();
            $lastRun.html('<span title="' + lastRun + '">' + formattedDate + '</span>');
        }

        for (var i = 0; i < scoreData.length; i++) {
            var item = scoreData[i];
            var score = data[item.field];
            if (score) {
                var scale = score >= item.divisor ? 100 : (score * 100) / item.divisor;
                $('#' + item.id).html(progressBarHtml(scale, item.barClass, score));
            } else {
                $('#' + item.id).empty();
            }
        }

        var $aiTh = $('th[data-i18n="geekbench.ai_score"]');
        try { $aiTh.tooltip('destroy'); } catch (e) {}
        $aiTh.attr('title', i18n.t('geekbench.ai_score_tooltip'));
        $aiTh.tooltip({ placement: 'top', container: 'body' });

        if (data.model_name && data.model_name.indexOf('*') !== -1) {
            $('#geekbench-alt-model-notice').removeClass('hide');
        } else {
            $('#geekbench-alt-model-notice').addClass('hide');
        }
    }

    function fetchMachineData() {
        $.getJSON(appUrl + '/module/geekbench/get_data/' + serialNumber, function(data) {
            applyGeekbenchTabData(data);
            $(document).trigger('geekbench:data', [data]);
        });
    }

    function showGeekbenchLoading() {
        $geekbenchView.addClass('hide');
        $geekbenchMsg.html(
            '<i class="fa fa-spinner fa-spin fa-2x"></i><br>' + i18n.t('geekbench.processing')
        );
        $(document).trigger('geekbench:loading');
    }

    $('#geekbench-recheck').on('click', function(e) {
        e.preventDefault();
        var $btn = $(this);
        if ($btn.hasClass('disabled')) {
            return false;
        }
        $btn.addClass('disabled').prop('disabled', true)
            .html('<i class="fa fa-spinner fa-spin"></i> ' + i18n.t('geekbench.processing'));
        showGeekbenchLoading();
        $.post(appUrl + '/module/geekbench/recheck_geekbench/' + serialNumber, {}, function(result) {
            if (result && result.status && result.data) {
                applyGeekbenchTabData(result.data);
                $(document).trigger('geekbench:data', [result.data]);
            } else {
                fetchMachineData();
            }
        }, 'json').fail(function() {
            fetchMachineData();
        }).always(function() {
            $btn.removeClass('disabled').prop('disabled', false)
                .text(i18n.t('geekbench.recheck'));
        });
        return false;
    });
});
</script>
