var GEEKBENCH_MAX_SCORES_VERSION = 7;

// Global variable to store the maximum scores
// Search order for maxima / bar length: Mac JSON, then placeholders, then
// Metal/OpenCL JSON (Apple chips only if an earlier source has no stat).
// AI Neural Engine Quantized comes from local geekbench_ai_neural_engine.json.
var geekbenchMaxScores = {
    score: 1000,
    multiscore: 10000,
    metal_score: 100000,
    opencl_score: 100000,
    cuda_score: 100000,
    ai_score: 100000
};

function geekbenchLocalMaxScoresValid(cachedScores, cacheTimestamp, maxAgeSeconds) {
    if (!cachedScores || typeof cachedScores !== 'object') {
        return false;
    }
    if ((parseInt(cachedScores.max_scores_version, 10) || 0) < GEEKBENCH_MAX_SCORES_VERSION) {
        return false;
    }
    var age = Math.floor(Date.now() / 1000) - (parseInt(cacheTimestamp, 10) || 0);
    return age < maxAgeSeconds;
}

// Flag to track if we're currently fetching data
var isFetchingGeekbenchScores = false;

// Fetch maximum scores when the page loads
$(document).ready(function() {
    // Prevent multiple initializations
    if (window.geekbenchInitialized) {
        return;
    }
    window.geekbenchInitialized = true;
    
    // Try to get cached values from localStorage first
    var cachedScores = null;
    var cacheTimestamp = 0;
    
    try {
        cachedScores = JSON.parse(localStorage.getItem('geekbenchMaxScores'));
        cacheTimestamp = parseInt(localStorage.getItem('geekbenchMaxScoresTimestamp') || '0', 10);
    } catch (e) {
        // If there's an error parsing the cached data, ignore it
        cachedScores = null;
    }
    
    // Check if the cache is still valid (version + less than 24 hours old)
    var cacheValid = geekbenchLocalMaxScoresValid(cachedScores, cacheTimestamp, 86400);
    
    if (cacheValid) {
        // Use the cached values
        geekbenchMaxScores = cachedScores;
    } else if (!isFetchingGeekbenchScores) {
        // Set flag to prevent duplicate requests
        isFetchingGeekbenchScores = true;
        
        // Fetch fresh values from the server
        $.getJSON(appUrl + '/module/geekbench/get_max_scores', function(data) {
            // Update global variable with fetched max scores
            geekbenchMaxScores = data;
            
            // Cache the values in localStorage
            try {
                localStorage.setItem('geekbenchMaxScores', JSON.stringify(data));
                localStorage.setItem('geekbenchMaxScoresTimestamp', String(Math.floor(Date.now() / 1000)));
            } catch (e) {
                // If localStorage is not available or quota is exceeded, just continue
            }
            
            // Reset the flag
            isFetchingGeekbenchScores = false;
        }).fail(function() {
            // Reset the flag on failure too
            isFetchingGeekbenchScores = false;
        });
    }
});

var formatGeekbenchScore = function(colNumber, row, scoreType, progressBarClass) {
    var col = $('td:eq(' + colNumber + ')', row),
        score = parseInt(col.text(), 10);
    
    if (score) {
        // Use the dynamic divisor from the global variable
        var divisor = geekbenchMaxScores[scoreType] || 1000;
        
        // Calculate scale - if score equals or exceeds the max, set to 100%
        var scale;
        if (score >= divisor) {
            scale = 100;
        } else {
            scale = (score * 100) / divisor;
        }
        
        col.html(progressBarHtml(scale, progressBarClass, score));
    }
};

// Usage
var formatGeekbench = function(colNumber, row) {
    formatGeekbenchScore(colNumber, row, 'score', 'progress-bar-info1');
};

var formatGeekbenchMulti = function(colNumber, row) {
    formatGeekbenchScore(colNumber, row, 'multiscore', 'progress-bar-info2');
};

var formatGeekbenchMetal = function(colNumber, row) {
    formatGeekbenchScore(colNumber, row, 'metal_score', 'progress-bar-info3');
};

var formatGeekbenchOpenCL = function(colNumber, row) {
    formatGeekbenchScore(colNumber, row, 'opencl_score', 'progress-bar-info4');
};

var formatGeekbenchCuda = function(colNumber, row) {
    formatGeekbenchScore(colNumber, row, 'cuda_score', 'progress-bar-info5');
};

var formatGeekbenchAi = function(colNumber, row) {
    formatGeekbenchScore(colNumber, row, 'ai_score', 'progress-bar-info5');
};

/**
 * Clean Geekbench / machine CPU description for listing/tab display.
 * Intel(R) Xeon(R) W-2150B CPU @ 3.00GHz @ 3.0 GHz (10 cores)
 * → Intel Xeon W-2150B @ 3.0 GHz (10 cores)
 */
var geekbenchCleanCpuDescription = function(description) {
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
    if (estimated) {
        s = 'Estimated ' + s;
    }
    return s;
};

var formatGeekbenchDescription = function(colNumber, row) {
    var cell = $('td:eq(' + colNumber + ')', row);
    cell.text(geekbenchCleanCpuDescription(cell.text()));
};
