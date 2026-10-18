
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once("../includes/db.php");

if (!isset($conn) || !$conn) {
    die("Database connection failed.");
}

$user_id = (int) $_SESSION['user_id'];

$sql = "
    SELECT
        ar.id,
        ar.created_at,
        ar.pathway,
        MAX(r.match_score) AS highest_score,
        SUBSTRING_INDEX(
            GROUP_CONCAT(
                r.career_name
                ORDER BY r.match_score DESC
                SEPARATOR ','
            ),
            ',',
            1
        ) AS top_recommendation,
        COUNT(r.recommendation_id) AS total_recommendations
    FROM assessment_responses ar
    LEFT JOIN recommendations r
        ON ar.id = r.response_id
    WHERE ar.user_id = ?
    GROUP BY ar.id, ar.created_at, ar.pathway
    ORDER BY ar.created_at DESC
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    error_log("History query preparation failed: " . mysqli_error($conn));
    die("Unable to load your assessment history. Please try again later.");
}

mysqli_stmt_bind_param($stmt, "i", $user_id);

if (!mysqli_stmt_execute($stmt)) {
    error_log("History query execution failed: " . mysqli_stmt_error($stmt));
    die("Unable to load your assessment history. Please try again later.");
}

$result = mysqli_stmt_get_result($stmt);

if (!$result) {
    die("Could not retrieve recommendation history.");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Recommendation History</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <style>
        body {
            min-height: 100vh;
        }

        .history-heading {
            color: #212529;
        }

        .history-table th,
        .history-table td {
            vertical-align: middle;
        }

        @media print {
            @page {
                margin: 15mm;
            }

            body {
                background: #fff !important;
                color: #000 !important;
                font-size: 11pt;
            }

            .no-print,
            .navbar,
            .action-column {
                display: none !important;
            }

            .container {
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .history-heading {
                color: #000 !important;
                margin-bottom: 20px !important;
            }

            .table-responsive {
                overflow: visible !important;
            }

            .history-table {
                width: 100% !important;
                border-collapse: collapse !important;
            }

            .history-table th,
            .history-table td {
                color: #000 !important;
                background: #fff !important;
                border: 1px solid #777 !important;
                padding: 8px !important;
            }

            .history-table thead th {
                font-weight: bold;
            }

            .badge {
                color: #000 !important;
                background: #fff !important;
                border: 1px solid #777 !important;
            }

            tr {
                break-inside: avoid;
            }
        }
    </style>
</head>

<body class="bg-light">

<nav class="navbar navbar-dark bg-primary no-print">
    <div class="container">
        <a href="../home.php" class="navbar-brand fw-bold">
            Career Recommendation System
        </a>

        <a href="../home.php" class="btn btn-light">
            Dashboard
        </a>
    </div>
</nav>

<div class="container py-5">

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h2 class="history-heading mb-0">My Recommendation History</h2>

        <button
            type="button"
            onclick="window.print()"
            class="btn btn-outline-primary no-print"
        >
            Print / Save History
        </button>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-hover bg-white align-middle history-table">

            <thead class="table-primary">
                <tr>
                    <th>Date</th>
                    <th>Pathway</th>
                    <th>Top Recommendation</th>
                    <th>Total Recommendations</th>
                    <th class="action-column">Action</th>
                </tr>
            </thead>

            <tbody>
            <?php if (mysqli_num_rows($result) > 0): ?>

                <?php while ($row = mysqli_fetch_assoc($result)): ?>

                    <?php
                    $pathwayValue = strtolower(
                        trim((string) ($row['pathway'] ?? ''))
                    );

                    $isAcademic = in_array(
                        $pathwayValue,
                        ['academic', 'academic path'],
                        true
                    );

                    $pathwayLabel = $isAcademic
                        ? 'Academic Path'
                        : 'Career Path';

                    $topRecommendation = $row['top_recommendation']
                        ?: 'Recommendations not generated yet';
                    ?>

                    <tr>
                        <td>
                            <?= !empty($row['created_at'])
                                ? htmlspecialchars(
                                    date("d M Y", strtotime($row['created_at']))
                                )
                                : 'N/A' ?>
                        </td>

                        <td>
                            <span class="badge <?= $isAcademic
                                ? 'text-bg-info'
                                : 'text-bg-primary' ?>">
                                <?= htmlspecialchars($pathwayLabel) ?>
                            </span>
                        </td>

                        <td>
                            <?= htmlspecialchars($topRecommendation) ?>
                        </td>

                        <td>
                            <?= (int) $row['total_recommendations'] ?>
                        </td>

                        <td class="action-column">
                            <a
                                href="view_recommendation.php?id=<?= (int) $row['id'] ?>"
                                class="btn btn-primary btn-sm"
                            >
                                View
                            </a>
                        </td>
                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="5" class="text-center py-4">
                        You have not completed any assessments yet.
                    </td>
                </tr>

            <?php endif; ?>
            </tbody>

        </table>
    </div>

</div>

</body>
</html>

<?php
mysqli_stmt_close($stmt);
?>
