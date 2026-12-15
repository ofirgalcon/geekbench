<div id="geekbench-summary-tab" class="col-lg-4">
		<style>
			/* Summary pills fill a ~40% value column, right-aligned. */
			#geekbench-summary-tab table {
				width: 100%;
				table-layout: fixed;
			}
			#geekbench-summary-tab table th {
				overflow: hidden;
				text-overflow: ellipsis;
				white-space: nowrap;
				vertical-align: middle;
				padding-right: 8px;
			}
			#geekbench-summary-tab table td {
				width: 40%;
				text-align: right;
				vertical-align: middle;
			}
			#geekbench-summary-tab td .progress {
				display: flex;
				width: 100%;
				max-width: 100%;
				box-sizing: border-box;
			}
		</style>
		<h4><?php
$geekbench_mask = '/local/geekbench_logo_sq.svg';
$geekbench_svg = (defined('PUBLIC_ROOT') ? PUBLIC_ROOT : '') . ltrim($geekbench_mask, '/');
if (function_exists('module_icon_html') && $geekbench_svg !== '' && is_readable($geekbench_svg)) {
    echo module_icon_html('mr-geekbench-icon', $geekbench_mask) . ' ';
}
?><span data-i18n="geekbench.geekbench"></span><a data-toggle="tab" data-i18n="[title]geekbench.geekbench" class="btn btn-xs pull-right" href="#geekbench-tab" aria-expanded="false"><i class="fa fa-arrow-right"></i></a></h4>
			<table class="table table-striped">
				<tr>
					<th data-i18n="geekbench.score"></th>
					<td id="geekbench-widget-score"></td>
				</tr>
				<tr>
					<th data-i18n="geekbench.multiscore"></th>
					<td id="geekbench-widget-multiscore"></td>
				</tr>
				<tr>
					<th data-i18n="geekbench.metal_score"></th>
					<td id="geekbench-widget-metal_score"></td>
				</tr>
				<tr>
					<th data-i18n="geekbench.ai_score"></th>
					<td id="geekbench-widget-ai_score"></td>
				</tr>
			</table>
	</div>


<script>
$(document).on('appReady', function(e, lang) {
    if (window.geekbenchWidgetInitialized) {
        return;
    }
    window.geekbenchWidgetInitialized = true;

    var $geekbenchMsg = $('#geekbench-msg').length ? $('#geekbench-msg') : $();
    var $geekbenchView = $('#geekbench-view').length ? $('#geekbench-view') : $();

    var progressBarKeys = ['score', 'multiscore', 'metal_score', 'ai_score'];
    var progressBarColors = { score: '1', multiscore: '2', metal_score: '3', ai_score: '5' };

    function updateProgressBar(elementId, score, maxScore) {
        if (!score) return;
        var scale = Math.min((score * 100) / maxScore, 100);
        var colorSuffix = progressBarColors[elementId];
        var $element = $('#geekbench-widget-' + elementId);
        if ($element.length) {
            $element.html(progressBarHtml(scale, 'progress-bar-info' + colorSuffix, score));
        }
    }

    function getMaxScoresAndRender(data) {
        var cachedScores = null;
        try {
            var raw = localStorage.getItem('geekbenchMaxScores');
            var ts = parseInt(localStorage.getItem('geekbenchMaxScoresTimestamp') || '0', 10);
            if (raw && (Math.floor(Date.now() / 1000) - ts) < 3600) {
                cachedScores = JSON.parse(raw);
                if (!cachedScores || (parseInt(cachedScores.max_scores_version, 10) || 0) < 7) {
                    cachedScores = null;
                }
            }
        } catch (e) {}

        if (cachedScores) {
            renderScores(data, cachedScores);
            return;
        }

        $.getJSON(appUrl + '/module/geekbench/get_max_scores', function(maxScores) {
            try {
                localStorage.setItem('geekbenchMaxScores', JSON.stringify(maxScores));
                localStorage.setItem('geekbenchMaxScoresTimestamp', String(Math.floor(Date.now() / 1000)));
            } catch (e) {}
            renderScores(data, maxScores);
        }).fail(function() {
            renderScores(data, {});
        });
    }

    function renderScores(data, maxScores) {
        for (var i = 0; i < progressBarKeys.length; i++) {
            var key = progressBarKeys[i];
            if (data[key] && maxScores[key]) {
                updateProgressBar(key, data[key], maxScores[key]);
            }
        }
    }

    function applyGeekbenchWidgetData(data) {
        if (!data || !data.score) {
            if ($geekbenchMsg.length) {
                $geekbenchMsg.text(i18n.t('no_data'));
            }
            return;
        }
        if ($geekbenchMsg.length) { $geekbenchMsg.text(''); }
        if ($geekbenchView.length) { $geekbenchView.removeClass('hide'); }
        getMaxScoresAndRender(data);
    }

    $(document).on('geekbench:loading', function() {
        $('#geekbench-widget-score, #geekbench-widget-multiscore, #geekbench-widget-metal_score, #geekbench-widget-ai_score')
            .html('<i class="fa fa-spinner fa-spin"></i>');
    });

    $(document).on('geekbench:data', function(e, data) {
        applyGeekbenchWidgetData(data);
    });

    $.getJSON(appUrl + '/module/geekbench/get_data/' + serialNumber, function(data) {
        applyGeekbenchWidgetData(data);
    }).fail(function() {
        if ($geekbenchMsg.length) {
            $geekbenchMsg.text(i18n.t('no_data'));
        }
    });
});
</script>