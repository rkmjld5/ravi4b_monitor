<?php
/*
=========================================================
RAVI4 PATIENT MONITORING SYSTEM
File: ecg_history.php

REVISED ECG DISPLAY

1. Patient-specific ECG history.
2. Patient and device identity.
3. Dark ECG monitor background.
4. Green ECG waveform.
5. Improved grid and waveform visibility.
6. Automatic vertical scaling.
7. CSV, PNG and PDF downloads.

DATABASE:
ecg_readings

SECURITY:
Both patient_id and device_id are compulsory.
=========================================================
*/

// -------------------------------------------------------
// 1. VERIFY PATIENT ACCESS
// -------------------------------------------------------

require_once __DIR__ . "/patient_access.php";

// -------------------------------------------------------
// 2. VERIFY DATABASE CONNECTION
// -------------------------------------------------------

if (!isset($db) || !($db instanceof mysqli)) {
    error_log("Ravi4 ECG history: Database unavailable.");
    die("Database connection is unavailable.");
}

// -------------------------------------------------------
// 3. VERIFY PATIENT AND DEVICE ID
// -------------------------------------------------------

$patient_id = trim((string)$patient_id);
$device_id = trim((string)$device_id);
$patient_name = trim((string)$patient_name);

if ($patient_id === "" || $device_id === "") {
    die("Patient access information is incomplete.");
}

// -------------------------------------------------------
// 4. RETRIEVE PATIENT-SPECIFIC ECG RECORDINGS
// -------------------------------------------------------

$sql = "
    SELECT
        id,
        patient_id,
        device_id,
        samples_json,
        mode,
        recorded_at,
        sample_rate,
        sample_count
    FROM ecg_readings
    WHERE patient_id = ?
      AND device_id = ?
    ORDER BY recorded_at DESC, id DESC
    LIMIT 50
";

$stmt = $db->prepare($sql);

if (!$stmt) {
    error_log("ECG prepare error: " . $db->error);
    die("Unable to load ECG history.");
}

$stmt->bind_param("ss", $patient_id, $device_id);

if (!$stmt->execute()) {
    error_log("ECG execute error: " . $stmt->error);
    $stmt->close();
    die("Unable to load ECG history.");
}

$result = $stmt->get_result();

$recordings = [];

while ($row = $result->fetch_assoc()) {

    if (
        $row["patient_id"] !== $patient_id ||
        $row["device_id"] !== $device_id
    ) {
        continue;
    }

    $recordings[] = $row;
}

$stmt->close();

// -------------------------------------------------------
// 5. SAFE HTML DISPLAY
// -------------------------------------------------------

function ravi4_ecg_h($value)
{
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// -------------------------------------------------------
// 6. PREPARE ECG DATA
// -------------------------------------------------------

$ecgData = [];

foreach ($recordings as $recording) {

    $samples = json_decode(
        $recording["samples_json"] ?? "",
        true
    );

    if (!is_array($samples)) {
        $samples = [];
    }

    $validSamples = [];

    foreach ($samples as $sample) {

        if (
            is_numeric($sample) &&
            is_finite((float)$sample)
        ) {
            $validSamples[] = (float)$sample;
        }
    }

    $ecgData[] = [
        "id" => (int)$recording["id"],
        "patient_id" => (string)$recording["patient_id"],
        "device_id" => (string)$recording["device_id"],
        "date" => (string)$recording["recorded_at"],
        "mode" => (string)$recording["mode"],
        "sample_rate" => (int)$recording["sample_rate"],
        "sample_count" => (int)$recording["sample_count"],
        "actual_samples" => count($validSamples),
        "samples" => $validSamples
    ];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Ravi4 ECG History</title>

<style>

/* -----------------------------------------------------
   GENERAL PAGE
----------------------------------------------------- */

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 15px;
    font-family: Arial, sans-serif;
    background: #eef2f6;
    color: #263238;
}

.container {
    max-width: 1200px;
    margin: auto;
}

/* -----------------------------------------------------
   HEADER
----------------------------------------------------- */

.header {
    background: #174a75;
    color: white;
    padding: 20px;
    border-radius: 9px;
    margin-bottom: 20px;
}

.header h2 {
    margin-top: 0;
}

.navigation a {
    display: inline-block;
    background: white;
    color: #174a75;
    padding: 9px 13px;
    margin: 5px 4px 0 0;
    text-decoration: none;
    border-radius: 5px;
    font-size: 14px;
}

.navigation a:hover {
    background: #dceaf5;
}

/* -----------------------------------------------------
   INFORMATION
----------------------------------------------------- */

.info {
    background: white;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 15px;
    line-height: 1.8;
}

/* -----------------------------------------------------
   RECORD CARD
----------------------------------------------------- */

.record-card {
    background: white;
    padding: 18px;
    border-radius: 8px;
    margin-bottom: 20px;
    box-shadow: 0 2px 7px rgba(0,0,0,0.08);
}

.record-card h3 {
    color: #174a75;
    margin-top: 0;
}

.metadata {
    line-height: 1.8;
    color: #465563;
    font-size: 14px;
}

.identity {
    background: #edf5fb;
    padding: 10px;
    border-radius: 5px;
    margin: 12px 0;
    line-height: 1.8;
    font-size: 14px;
}

/* -----------------------------------------------------
   ECG GRAPH CONTAINER
----------------------------------------------------- */

.ecg-heading {
    color: #174a75;
    margin-top: 22px;
    margin-bottom: 8px;
}

.ecg-subtitle {
    font-size: 12px;
    color: #657586;
    margin-bottom: 8px;
}

/* -----------------------------------------------------
   ECG CANVAS
----------------------------------------------------- */

.ecg-canvas {
    width: 100%;
    height: 360px;
    display: block;

    background: #06130e;

    border: 2px solid #193b2c;
    border-radius: 7px;

    margin-top: 10px;

    box-shadow:
        inset 0 0 15px rgba(0,0,0,0.7),
        0 2px 8px rgba(0,0,0,0.15);
}

/* -----------------------------------------------------
   ECG MEASUREMENTS
----------------------------------------------------- */

.ecg-statistics {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 12px;
}

.ecg-stat {
    flex: 1;
    min-width: 145px;
    background: #edf5fb;
    padding: 10px;
    border-radius: 5px;
    font-size: 13px;
}

.ecg-stat strong {
    display: block;
    color: #174a75;
    margin-bottom: 5px;
}

/* -----------------------------------------------------
   DOWNLOAD BUTTONS
----------------------------------------------------- */

.download-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 16px;
}

.download-buttons button {
    border: none;
    padding: 11px 16px;
    border-radius: 5px;
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
    color: white;
}

.download-buttons button:hover {
    opacity: 0.85;
}

.csv-button {
    background: #16834a;
}

.png-button {
    background: #1769aa;
}

.pdf-button {
    background: #bd3434;
}

.download-note {
    color: #667788;
    font-size: 12px;
    margin-top: 10px;
}

.sample-warning {
    color: #a35b00;
    font-size: 13px;
    margin-top: 8px;
}

.no-data {
    background: white;
    padding: 20px;
    border-radius: 8px;
    color: #667788;
}

.footer {
    text-align: center;
    color: #778899;
    font-size: 13px;
    margin: 25px 0;
}

@media (max-width: 600px) {

    .download-buttons {
        flex-direction: column;
    }

    .download-buttons button {
        width: 100%;
    }

    .ecg-canvas {
        height: 300px;
    }

}

@media print {

    .navigation,
    .download-buttons,
    .download-note {
        display: none;
    }

}

</style>

</head>

<body>

<div class="container">

<!-- PAGE HEADER -->

<div class="header">

    <h2>Patient ECG History</h2>

    <p>
        Patient:
        <strong><?php echo ravi4_ecg_h($patient_name); ?></strong>
    </p>

    <p>
        Patient ID:
        <?php echo ravi4_ecg_h($patient_id); ?>
    </p>

    <p>
        Device ID:
        <?php echo ravi4_ecg_h($device_id); ?>
    </p>

    <div class="navigation">

        <a href="index.php">Dashboard</a>

        <a href="history.php">Reading History</a>

        <a href="ecg_history.php">ECG History</a>

        <a href="alerts.php">Alerts</a>

        <a href="logout.php">Logout</a>

    </div>

</div>

<!-- RECORDING INFORMATION -->

<div class="info">

    <strong>Logged-in patient:</strong>
    <?php echo ravi4_ecg_h($patient_id); ?>

    <br>

    <strong>Assigned controller:</strong>
    <?php echo ravi4_ecg_h($device_id); ?>

    <br>

    <strong>Total ECG recordings displayed:</strong>
    <?php echo count($recordings); ?>

    <br>

    Maximum records displayed: 50

    <br>

    Newest recording appears first.

    <br>

    Records are filtered by patient ID and device ID.

</div>

<!-- ECG RECORDINGS -->

<?php if (count($recordings) > 0): ?>

    <?php foreach ($recordings as $index => $recording): ?>

        <?php

        $samples = $ecgData[$index]["samples"];

        $recordingId = (int)$recording["id"];

        $storedCount = (int)$recording["sample_count"];

        $decodedCount = count($samples);

        ?>

        <div class="record-card">

            <h3>
                ECG Recording #<?php echo $recordingId; ?>
            </h3>

            <div class="identity">

                <strong>Patient ID:</strong>
                <?php echo ravi4_ecg_h($recording["patient_id"]); ?>

                <br>

                <strong>Device ID:</strong>
                <?php echo ravi4_ecg_h($recording["device_id"]); ?>

            </div>

            <div class="metadata">

                <strong>Date / Time:</strong>
                <?php echo ravi4_ecg_h($recording["recorded_at"]); ?>

                <br>

                <strong>Sample Rate:</strong>
                <?php echo (int)$recording["sample_rate"]; ?>
                samples/second

                <br>

                <strong>Stored Sample Count:</strong>
                <?php echo $storedCount; ?>

                <br>

                <strong>Decoded Sample Count:</strong>
                <?php echo $decodedCount; ?>

                <br>

                <strong>Mode:</strong>
                <?php echo ravi4_ecg_h($recording["mode"]); ?>

            </div>

            <?php if (
                $decodedCount > 1 &&
                $storedCount === $decodedCount
            ): ?>

                <h3 class="ecg-heading">
                    ECG Waveform
                </h3>

                <div class="ecg-subtitle">
                    Green trace: recorded ADC samples.
                    Display uses automatic vertical scaling.
                </div>

                <canvas
                    class="ecg-canvas"
                    id="ecg_canvas_<?php echo $recordingId; ?>"
                    width="1600"
                    height="360">
                </canvas>

                <div
                    class="ecg-statistics"
                    id="ecg_stats_<?php echo $recordingId; ?>">
                </div>

                <div class="download-buttons">

                    <button
                        type="button"
                        class="csv-button"
                        onclick="downloadECGCSV(<?php echo $recordingId; ?>)">
                        Download CSV
                    </button>

                    <button
                        type="button"
                        class="png-button"
                        onclick="downloadECGPNG(<?php echo $recordingId; ?>)">
                        Download PNG
                    </button>

                    <button
                        type="button"
                        class="pdf-button"
                        onclick="downloadECGPDF(<?php echo $recordingId; ?>)">
                        Download PDF
                    </button>

                </div>

                <div class="download-note">
                    PDF opens a print-ready report.
                    Select Save as PDF in the print window.
                </div>

            <?php else: ?>

                <p class="sample-warning">
                    ECG waveform is unavailable or the decoded
                    sample count does not match the stored count.
                </p>

            <?php endif; ?>

        </div>

    <?php endforeach; ?>

<?php else: ?>

    <div class="no-data">

        No ECG recordings were found for this patient
        and device.

    </div>

<?php endif; ?>

<div class="footer">
    Ravi4 Patient Monitoring System
</div>

</div>

<script>

// -------------------------------------------------------
// ECG DATA
// -------------------------------------------------------

const ECG_RECORDINGS = <?php

echo json_encode(
    $ecgData,
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_HEX_AMP |
    JSON_INVALID_UTF8_SUBSTITUTE
);

?>;


// -------------------------------------------------------
// DRAW ECG GRID AND WAVEFORM
// -------------------------------------------------------

function drawECGGraph(recording) {

    const samples = recording.samples;

    const canvas = document.getElementById(
        "ecg_canvas_" + recording.id
    );

    if (!canvas || samples.length < 2) {
        return;
    }

    const ctx = canvas.getContext("2d");

    const cssWidth = canvas.clientWidth;

    const cssHeight = canvas.clientHeight;

    const pixelRatio = Math.max(
        1,
        window.devicePixelRatio || 1
    );

    canvas.width = Math.round(cssWidth * pixelRatio);

    canvas.height = Math.round(cssHeight * pixelRatio);

    const width = canvas.width;

    const height = canvas.height;

    ctx.setTransform(1, 0, 0, 1, 0, 0);

    ctx.clearRect(0, 0, width, height);

    // ---------------------------------------------------
    // BACKGROUND
    // ---------------------------------------------------

    ctx.fillStyle = "#06130e";

    ctx.fillRect(0, 0, width, height);

    // ---------------------------------------------------
    // MINOR GRID
    // ---------------------------------------------------

    const minor = 20 * pixelRatio;

    ctx.beginPath();

    ctx.strokeStyle = "rgba(60, 150, 90, 0.23)";

    ctx.lineWidth = 1 * pixelRatio;

    for (let x = 0; x <= width; x += minor) {

        ctx.moveTo(x, 0);

        ctx.lineTo(x, height);

    }

    for (let y = 0; y <= height; y += minor) {

        ctx.moveTo(0, y);

        ctx.lineTo(width, y);

    }

    ctx.stroke();

    // ---------------------------------------------------
    // MAJOR GRID
    // ---------------------------------------------------

    const major = 100 * pixelRatio;

    ctx.beginPath();

    ctx.strokeStyle = "rgba(70, 190, 110, 0.42)";

    ctx.lineWidth = 1.4 * pixelRatio;

    for (let x = 0; x <= width; x += major) {

        ctx.moveTo(x, 0);

        ctx.lineTo(x, height);

    }

    for (let y = 0; y <= height; y += major) {

        ctx.moveTo(0, y);

        ctx.lineTo(width, y);

    }

    ctx.stroke();

    // ---------------------------------------------------
    // FIND ACTUAL SAMPLE RANGE
    // ---------------------------------------------------

    let minValue = samples[0];

    let maxValue = samples[0];

    let sum = 0;

    for (let i = 0; i < samples.length; i++) {

        const value = samples[i];

        if (value < minValue) {
            minValue = value;
        }

        if (value > maxValue) {
            maxValue = value;
        }

        sum += value;

    }

    const average = sum / samples.length;

    const range = maxValue - minValue;

    // ---------------------------------------------------
    // VERTICAL DISPLAY SCALE
    // ---------------------------------------------------

    const padding = 25 * pixelRatio;

    const plotHeight = height - (padding * 2);

    const plotWidth = width;

    let lowerLimit = minValue;

    let upperLimit = maxValue;

    // Add a small margin around the actual range.
    if (range > 0) {

        const margin = range * 0.08;

        lowerLimit = minValue - margin;

        upperLimit = maxValue + margin;

    } else {

        lowerLimit = minValue - 1;

        upperLimit = maxValue + 1;

    }

    // ---------------------------------------------------
    // DRAW CENTER REFERENCE LINE
    // ---------------------------------------------------

    const centerY = height / 2;

    ctx.beginPath();

    ctx.strokeStyle = "rgba(120, 190, 130, 0.35)";

    ctx.lineWidth = 1 * pixelRatio;

    ctx.setLineDash([5 * pixelRatio, 5 * pixelRatio]);

    ctx.moveTo(0, centerY);

    ctx.lineTo(width, centerY);

    ctx.stroke();

    ctx.setLineDash([]);

    // ---------------------------------------------------
    // DRAW ECG WAVEFORM
    // ---------------------------------------------------

    ctx.beginPath();

    ctx.lineJoin = "round";

    ctx.lineCap = "round";

    for (let i = 0; i < samples.length; i++) {

        const x =
            (i / (samples.length - 1)) * plotWidth;

        const normalized =
            (samples[i] - lowerLimit) /
            (upperLimit - lowerLimit);

        const y =
            padding +
            (1 - normalized) * plotHeight;

        if (i === 0) {

            ctx.moveTo(x, y);

        } else {

            ctx.lineTo(x, y);

        }

    }

    // Green glow.

    ctx.shadowColor = "#00ff66";

    ctx.shadowBlur = 7 * pixelRatio;

    ctx.strokeStyle = "#00ff66";

    ctx.lineWidth = 2.8 * pixelRatio;

    ctx.stroke();

    ctx.shadowBlur = 0;

    // ---------------------------------------------------
    // SAMPLE STATISTICS
    // ---------------------------------------------------

    const stats = document.getElementById(
        "ecg_stats_" + recording.id
    );

    if (stats) {

        stats.innerHTML = `
            <div class="ecg-stat">
                <strong>Minimum ADC</strong>
                ${minValue.toFixed(0)}
            </div>

            <div class="ecg-stat">
                <strong>Maximum ADC</strong>
                ${maxValue.toFixed(0)}
            </div>

            <div class="ecg-stat">
                <strong>Average ADC</strong>
                ${average.toFixed(2)}
            </div>

            <div class="ecg-stat">
                <strong>ADC Variation</strong>
                ${range.toFixed(0)}
            </div>

            <div class="ecg-stat">
                <strong>Samples</strong>
                ${samples.length}
            </div>
        `;

    }

}


// -------------------------------------------------------
// DRAW ALL ECG RECORDINGS
// -------------------------------------------------------

function drawAllECGGraphs() {

    ECG_RECORDINGS.forEach(function(recording) {

        drawECGGraph(recording);

    });

}

document.addEventListener(
    "DOMContentLoaded",
    drawAllECGGraphs
);


// -------------------------------------------------------
// REDRAW ON WINDOW RESIZE
// -------------------------------------------------------

let ecgResizeTimer = null;

window.addEventListener("resize", function() {

    clearTimeout(ecgResizeTimer);

    ecgResizeTimer = setTimeout(function() {

        drawAllECGGraphs();

    }, 150);

});


// -------------------------------------------------------
// FIND RECORDING
// -------------------------------------------------------

function getECGRecording(recordingId) {

    return ECG_RECORDINGS.find(function(recording) {

        return recording.id === recordingId;

    });

}


// -------------------------------------------------------
// DOWNLOAD CSV
// -------------------------------------------------------

function downloadECGCSV(recordingId) {

    const recording = getECGRecording(recordingId);

    if (!recording || recording.samples.length === 0) {

        alert("ECG sample data is not available.");

        return;
    }

    let csv = "Sample Number,Time (seconds),ECG Value\n";

    recording.samples.forEach(function(value, index) {

        const time = recording.sample_rate > 0
            ? (index / recording.sample_rate).toFixed(6)
            : "";

        csv +=
            (index + 1) + "," +
            time + "," +
            value + "\n";

    });

    const blob = new Blob(
        ["\uFEFF" + csv],
        { type: "text/csv;charset=utf-8;" }
    );

    const url = URL.createObjectURL(blob);

    const link = document.createElement("a");

    link.href = url;

    link.download =
        "ECG_" +
        recording.patient_id + "_" +
        recording.device_id + "_" +
        recordingId + ".csv";

    document.body.appendChild(link);

    link.click();

    document.body.removeChild(link);

    URL.revokeObjectURL(url);

}


// -------------------------------------------------------
// DOWNLOAD PNG
// -------------------------------------------------------

function downloadECGPNG(recordingId) {

    const recording = getECGRecording(recordingId);

    if (!recording) {

        alert("ECG recording not found.");

        return;
    }

    const canvas = document.getElementById(
        "ecg_canvas_" + recordingId
    );

    if (!canvas) {

        alert("ECG graph is not available.");

        return;
    }

    const link = document.createElement("a");

    link.href = canvas.toDataURL("image/png");

    link.download =
        "ECG_" +
        recording.patient_id + "_" +
        recording.device_id + "_" +
        recordingId + ".png";

    document.body.appendChild(link);

    link.click();

    document.body.removeChild(link);

}


// -------------------------------------------------------
// PRINT / SAVE PDF
// -------------------------------------------------------

function downloadECGPDF(recordingId) {

    const recording = getECGRecording(recordingId);

    if (!recording) {

        alert("ECG recording not found.");

        return;
    }

    const canvas = document.getElementById(
        "ecg_canvas_" + recordingId
    );

    if (!canvas) {

        alert("ECG graph is not available.");

        return;
    }

    const graphImage = canvas.toDataURL("image/png");

    const printWindow = window.open("", "_blank");

    if (!printWindow) {

        alert(
            "Please allow pop-ups for this website."
        );

        return;
    }

    function escapeHTML(value) {

        return String(value ?? "").replace(
            /[&<>"']/g,
            function(character) {

                const replacements = {
                    "&": "&amp;",
                    "<": "&lt;",
                    ">": "&gt;",
                    '"': "&quot;",
                    "'": "&#039;"
                };

                return replacements[character];

            }
        );

    }

    const reportHTML = `
        <!DOCTYPE html>
        <html>
        <head>

            <meta charset="UTF-8">

            <title>ECG Recording ${recordingId}</title>

            <style>

                body {
                    font-family: Arial, sans-serif;
                    padding: 25px;
                    color: #263238;
                }

                h2 {
                    color: #174a75;
                    text-align: center;
                }

                .details {
                    line-height: 1.9;
                    margin-bottom: 25px;
                }

                img {
                    width: 100%;
                    border: 1px solid #ccc;
                }

                @media print {

                    body {
                        padding: 10px;
                    }

                }

            </style>

        </head>

        <body>

            <h2>Patient ECG Report</h2>

            <div class="details">

                <strong>Patient:</strong>
                ${escapeHTML(<?php echo json_encode($patient_name); ?>)}
                <br>

                <strong>Patient ID:</strong>
                ${escapeHTML(recording.patient_id)}
                <br>

                <strong>Device ID:</strong>
                ${escapeHTML(recording.device_id)}
                <br>

                <strong>Recording ID:</strong>
                ${recording.id}
                <br>

                <strong>Date / Time:</strong>
                ${escapeHTML(recording.date)}
                <br>

                <strong>Sample Rate:</strong>
                ${recording.sample_rate} samples/second
                <br>

                <strong>Sample Count:</strong>
                ${recording.sample_count}
                <br>

                <strong>Mode:</strong>
                ${escapeHTML(recording.mode)}

            </div>

            <h3>ECG Waveform</h3>

            <img src="${graphImage}" alt="ECG Graph">

        </body>
        </html>
    `;

    printWindow.document.open();

    printWindow.document.write(reportHTML);

    printWindow.document.close();

    printWindow.onload = function() {

        printWindow.focus();

        printWindow.print();

    };

}

</script>

</body>
</html>
