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



require("../api/gemini.php");


if (

    !isset($_SESSION['career_data']) ||

    !is_array($_SESSION['career_data'])

) {

    header("Location: questionnaire.php");

    exit();

}


$userData = $_SESSION['career_data'];


$pathwayValue = strtolower(trim($userData['pathway'] ?? ''));



if (in_array($pathwayValue, ['career', 'career path'], true)) {

    $pathway = 'Career Path';

} elseif (in_array($pathwayValue, ['academic', 'academic path'], true)) {

    $pathway = 'Academic Path';

} else {

    header("Location: questionnaire.php");

    exit();

}


$userData['pathway'] = $pathway;

$userStatus = $userData['user_status'] ?? 'Not specified'; 

$staticCareers = require("../database/career_data.php");

if (!is_array($staticCareers)) {
    $staticCareers = [];
}

$careersByName = [];
foreach ($staticCareers as $staticCareer) {
    if (!is_array($staticCareer) || empty($staticCareer['name'])) {
        continue;
    }

    $key = strtolower(trim((string) $staticCareer['name']));
    $staticCareer['category'] = $staticCareer['category'] ?? '';
    $staticCareer['skills'] = is_array($staticCareer['skills'] ?? null)
        ? $staticCareer['skills']
        : [];
    $staticCareer['environment'] = is_array($staticCareer['environment'] ?? null)
        ? $staticCareer['environment']
        : [];
    $staticCareer['description'] = $staticCareer['description'] ?? '';
    $careersByName[$key] = $staticCareer;
}

$careerSql = "SELECT career_id, career_name, description, required_skills,
                     work_environment, category, is_active
              FROM careers
              ORDER BY career_id ASC";
$careerResult = mysqli_query($conn, $careerSql);

if (!$careerResult) {
    error_log('Career database query failed: ' . mysqli_error($conn));
    die('Unable to load career profiles. Please try again later.');
}

while ($row = mysqli_fetch_assoc($careerResult)) {
    $careerName = trim((string) ($row['career_name'] ?? ''));
    if ($careerName === '') {
        continue;
    }

    $key = strtolower($careerName);

    unset($careersByName[$key]);

    if ((int) ($row['is_active'] ?? 0) !== 1) {
        continue;
    }

    $splitValues = static function ($value) {
        if (is_array($value)) {
            $parts = $value;
        } else {
            $parts = explode(',', (string) $value);
        }

        $parts = array_map(static function ($item) {
            return trim((string) $item);
        }, $parts);

        return array_values(array_unique(array_filter($parts, static function ($item) {
            return $item !== '';
        })));
    };

    $categories = $splitValues($row['category'] ?? '');
    $skills = $splitValues($row['required_skills'] ?? '');
    $environments = $splitValues($row['work_environment'] ?? '');

    $careersByName[$key] = [
        'name' => $careerName,
        'description' => (string) ($row['description'] ?? ''),
        'category' => count($categories) > 1
            ? $categories
            : ($categories[0] ?? ''),
        'skills' => $skills,
        'environment' => $environments,
        'career_id' => (int) ($row['career_id'] ?? 0),
        'source' => 'database'
    ];
}

mysqli_free_result($careerResult);
$careers = array_values($careersByName);

$interests = $userData['interest'] ?? [];

$skill = $userData['skill'] ?? '';

$environment = $userData['environment'] ?? '';

$goals = $userData['goal'] ?? [];

$recommendedCareers = [];

$academicPathSelected = ($pathway === 'Academic Path');

$aiProfile = analyzeUserProfile($userData);


if (empty($aiProfile)) {



    $aiProfile = [



        "confidence" => "Medium",



        "motivation" => "Medium",



        "technical" => 50,



        "creativity" => 50,



        "leadership" => 50,



        "communication" => 50,



        "problem_solving" => 50,



        "recommended_careers" => []



    ];



}


if (



    !isset($aiProfile['recommended_careers']) ||



    !is_array($aiProfile['recommended_careers'])



) {



    $aiProfile['recommended_careers'] = [];



}


if (!$academicPathSelected) {

    foreach ($careers as $career) {



        $score = 0;



        $reasons = [];


        if (



            (isset($career['category']) &&



            is_string($career['category']) &&



            in_array($career['category'], $interests))



            ||



            (isset($career['category']) &&



            is_array($career['category']) &&



            count(



                array_intersect(



                    $career['category'],



                    $interests



                )



            ) > 0)



        ) {

            $score += 40;


            if (!empty($interests)) {

                $reasons[] =

                   "you selected " .

                    implode(", ", $interests) .

                    " as an area of interest";

            }

        }

        if (

            isset($career['skills']) &&

            is_array($career['skills']) &&

            in_array($skill, $career['skills'])


        ) {

            $score += 30;

            if (!empty($skill)) {



                $reasons[] =



                    "your strongest skill is " .



                    $skill;



            }



        }



        if (



            isset($career['environment']) &&



            is_array($career['environment']) &&



            in_array($environment, $career['environment'])



        ) {


            $score += 20;

            if (!empty($environment)) {



                $reasons[] =



                    "you prefer a " .



                    $environment .



                    " work environment";

            }

        }


        if (!empty($goals)) {

            if (



                in_array("High Salary", $goals)



                &&



                in_array(



                    $career['name'],



                    [



                        "Software Developer",



                        "AI / Machine Learning Engineer",



                        "Financial Analyst",



                        "Cybersecurity Analyst",



                        "Project Manager"



                    ]



                )



            ) {


                $score += 10;



            }



            $reasons[] =



                "you identified " .



                implode(", ", $goals) .



                " as important career goals";



        }



        if (



            in_array(



                $career['name'],



                $aiProfile['recommended_careers']



            )



        ) {



            $score += 20;





            $reasons[] =



                "AI identified this career as a strong match based on your written responses";



        }


        if (



            (



                is_string($career['category'] ?? '')



                &&



                $career['category'] === "Technology"



            )



            &&



            ($aiProfile['technical'] ?? 50) >= 80



        ) {


            $score += 10;


            $reasons[] =



                "your responses demonstrate strong technical ability";



        }


        if (



            ($aiProfile['creativity'] ?? 50) >= 80



        ) {


            $careerDescription =



                $career['description'] ?? '';


            if (



                stripos(



                    $careerDescription,



                    "creative"



                ) !== false



            ) {


                $score += 10;





                $reasons[] =



                    "your responses indicate strong creativity";

            }



        }



        if (



            ($aiProfile['leadership'] ?? 50) >= 80



        ) {


            if (



                stripos(



                    $career['name'],



                    "Manager"



                ) !== false



            ) {





                $score += 10;





                $reasons[] =



                    "you demonstrated leadership qualities";



            }



        }



        if ($score >= 40) {





            $career['score'] = $score;



            if (!empty($reasons)) {





                $ruleExplanation =



                    "This career was recommended because "



                    . implode(", ", $reasons)



                    . ".";





            } else {





                $ruleExplanation =



                    "This career was identified as a possible match based on your assessment responses.";



            }





            $career['explanation'] = $ruleExplanation;





            $recommendedCareers[] = $career;



        }



    }





    usort(



        $recommendedCareers,



        function ($a, $b) {



            return $b['score'] - $a['score'];



        }



    );


    $recommendedCareers =



        array_slice(



            $recommendedCareers,



            0,



            5



        );





    for (



        $i = 0;



        $i < min(2, count($recommendedCareers));



        $i++



    ) {





        $recommendedCareers[$i]['explanation'] =



            generateCareerExplanation(



                $recommendedCareers[$i]['name'],



                $userData,



                $recommendedCareers[$i]['explanation'],



                $aiProfile



            );



    }



}


//---- ACADEMIC PATH RECOMMENDATION ENGINE---- //

$recommendedAcademic = [];

if ($academicPathSelected) {

    $academicData = require("../database/academic_data.php");

    if (!is_array($academicData)) {
        $academicData = [];
    }

    $userInterests = $userData['interest'] ?? [];

    $userInterests = is_array($userInterests)
        ? array_map('strtolower', $userInterests)
        : [strtolower((string) $userInterests)];

    $userSkill = strtolower(
        trim((string) ($userData['skill'] ?? ''))
    );

    $userGoalValues = $userData['goal'] ?? [];

    $userGoalValues = is_array($userGoalValues)
        ? array_map('strtolower', $userGoalValues)
        : [strtolower((string) $userGoalValues)];

    foreach ($academicData as $programme) {

        if (!is_array($programme) || empty($programme['name'])) {
            continue;
        }

        $score = 0;
        $reasons = [];

        $programmeInterests = array_map(
            'strtolower',
            $programme['interests'] ?? []
        );

        $programmeCategories = array_map(
            'strtolower',
            $programme['category'] ?? []
        );

        $programmeSkills = array_map(
            'strtolower',
            $programme['skills'] ?? []
        );

        $interestMatches = array_intersect(
            $userInterests,
            array_unique(
                array_merge(
                    $programmeInterests,
                    $programmeCategories
                )
            )
        );

        if (!empty($interestMatches)) {

            $score += min(
                40,
                count($interestMatches) * 20
            );

            $reasons[] =
                'matches your interests in ' .
                implode(
                    ', ',
                    array_map('ucfirst', $interestMatches)
                );
        }

        if (
            $userSkill !== '' &&
            in_array($userSkill, $programmeSkills, true)
        ) {

            $score += 30;

            $reasons[] =
                'aligns with your selected skill of ' .
                trim((string) ($userData['skill'] ?? ''));
        }

        if (!empty($userGoalValues)) {

            $score += 10;

            $reasons[] =
                'can support your stated learning and future goals';
        }

        if ($score === 0) {

            $score = 20;

            $reasons[] =
                'offers a possible alternative to explore';
        }

        $score = min(100, $score);

        $programme['score'] = $score;

        $programme['explanation'] =
            'This programme ' .
            implode('; ', $reasons) .
            '. Review the entry guidance and confirm requirements with the provider.';

        $recommendedAcademic[] = $programme;
    }

    usort(
        $recommendedAcademic,
        static function ($a, $b) {
            return $b['score'] <=> $a['score'];
        }
    );

    $recommendedAcademic = array_slice(
        $recommendedAcademic,
        0,
        5
    );
}

$response_id =

    $_SESSION['response_id'] ?? 0;

if ($response_id > 0) {

    $itemsToSave = $academicPathSelected
        ? $recommendedAcademic
        : $recommendedCareers;

    $deleteStmt = mysqli_prepare(
        $conn,
        "DELETE FROM recommendations WHERE response_id = ?"
    );

    if (!$deleteStmt) {
        die("Unable to prepare recommendation update.");
    }

    mysqli_stmt_bind_param($deleteStmt, "i", $response_id);

    if (!mysqli_stmt_execute($deleteStmt)) {
        die("Unable to update previous recommendations.");
    }

    mysqli_stmt_close($deleteStmt);

    $insertStmt = mysqli_prepare(
        $conn,
        "INSERT INTO recommendations
        (response_id, match_score, career_name, explanation)
        VALUES (?, ?, ?, ?)"
    );

    if (!$insertStmt) {
        die("Unable to prepare recommendation saving.");
    }

    foreach ($itemsToSave as $item) {

        $itemName = (string) ($item['name'] ?? '');
        $itemScore = (int) ($item['score'] ?? 0);
        $itemExplanation = (string) ($item['explanation'] ?? '');

        if ($itemName === '') {
            continue;
        }

        mysqli_stmt_bind_param(
            $insertStmt,
            "iiss",
            $response_id,
            $itemScore,
            $itemName,
            $itemExplanation
        );

        if (!mysqli_stmt_execute($insertStmt)) {
            error_log(
                'Recommendation insert failed: ' .
                mysqli_stmt_error($insertStmt)
            );

            die("Unable to save recommendations. Please try again.");
        }
    }

    mysqli_stmt_close($insertStmt);
}


function getFutureBenefits($careerName, $category)

{
    switch ($category) {
        case 'Technology':
            return "This pathway can help you build practical technical skills, gain industry experience and prepare for future opportunities in the technology sector.";
        case 'Business':
            return "This pathway can help you develop professional, leadership and decision-making skills that can support career progression across different business environments.";
        case 'Healthcare':
            return "This pathway can help you develop professional and practical skills that can support progression into healthcare-related roles and further professional development.";
        case 'Education':
            return "This pathway can help you develop communication, analytical and professional skills that can support teaching, research, consultancy or further academic development.";
        case 'Creative Arts':
            return "This pathway can help you develop creative and practical skills that can support portfolio development, professional opportunities and further specialisation.";

        case 'Finance':
            return "This pathway can help you strengthen analytical and financial skills that can support professional development and progression within finance-related roles.";

        default:

            return "This recommendation can help you identify relevant skills to develop, explore further learning opportunities and understand possible future career directions.";

    }

}


function getNextSteps($careerName, $userStatus)

{

    $steps = [

        "Review the skills, knowledge and qualifications commonly required for " . $careerName . ".",



        "Compare your current skills and qualifications with the requirements of this career and identify any gaps.",



        "Explore relevant learning resources, professional development opportunities and industry requirements."

    ];



    if ($userStatus === 'Graduate') {



        $steps[] = "Search for suitable graduate programmes, entry-level vacancies and junior positions related to " . $careerName . ".";



        $steps[] = "Prepare a tailored CV, update your professional profile and practise interview questions relevant to this career.";



        $steps[] = "Consider professional certifications, networking events or relevant work experience to strengthen your employability.";



    } elseif ($userStatus === 'Student') {



        $steps[] = "Choose relevant academic modules, coursework and projects that develop skills required for " . $careerName . ".";



        $steps[] = "Look for internships, placements, volunteering opportunities or practical projects related to this career.";



        $steps[] = "Speak with lecturers, career advisers or professionals in the field to understand the qualifications and experience you should work towards.";



    } else {



        $steps[] = "Explore appropriate education, training or employment opportunities related to " . $careerName . ".";



    }



    return $steps;

}
?>


<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
    <meta

        name="viewport"

        content="width=device-width, initial-scale=1.0"
>
    <title>

        <?php

        echo $pathway === 'Academic Path'

            ? 'Academic Recommendations'

            : 'Career Recommendations';

        ?>

    </title>

    <link

        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"

        rel="stylesheet"
    >
    <style>

        @media print {

            .navbar,

            .no-print,

            .btn{

                display: none !important;

            }

            body {

                 background: #fff !important;
                 color: #000 !important;
            }

             .card {
        box-shadow: none !important;
        border: 1px solid #ddd !important;
        break-inside: avoid;
    }

            .recommendation-card {

                box-shadow: none !important;

                border: 1px solid #ddd !important;

                page-break-inside: avoid;

            }
            .future-benefits {

                background: white !important;

                border: 1px solid #ddd !important;

            }

        }

    </style>

</head>

<body class="bg-light">

<nav class="navbar navbar-dark bg-primary shadow-sm">

    <div class="container">

        <a

            href="../index.php"

            class="navbar-brand fw-bold"

            >

            Career Recommendation System

        </a>

    </div>

</nav>


<div class="container py-5">


    <div class="text-center mb-5">


      <h1 class="fw-bold">


            <?php



            if ($pathway === 'Academic Path') {



                echo "Your Academic Pathway";



            } else {



                echo "Your Career Recommendations";



            }



            ?>

        </h1>


        <p class="text-muted">

            You selected:

            <strong>

                <?php echo htmlspecialchars($pathway); ?>

            </strong>

        </p>

    </div>

    <div class="row justify-content-center mb-5">

        <div class="col-lg-10">

            <div class="card shadow-sm border-0">

                <div class="card-body p-4">

                    <div class="row text-center">

                        <div class="col-md-4 mb-3 mb-md-0">

                            <small class="text-muted d-block mb-1">

                                Current Status

                            </small>


                            <h5 class="fw-bold mb-0">



                                <?php



                                echo htmlspecialchars(



                                    $userStatus



                                );



                                ?>



                            </h5>





                        </div>





                        <div class="col-md-4 mb-3 mb-md-0">





                            <small class="text-muted d-block mb-1">



                                Guidance Type



                            </small>





                            <h5 class="fw-bold mb-0">



                                <?php



                                echo htmlspecialchars(



                                    $pathway



                                );



                                ?>



                            </h5>





                        </div>





                        <div class="col-md-4">





                            <small class="text-muted d-block mb-1">



                                Assessment



                            </small>





                            <h5 class="fw-bold mb-0">



                                Personalised



                            </h5>





                        </div>





                    </div>





                </div>





            </div>





        </div>





    </div>





    <?php if ($pathway === 'Career Path'): ?>





        <div class="text-center mb-5">





            <p class="text-muted">



                Based on your interests, skills, preferences



                and assessment responses, the following



                careers may suit you.



            </p>





        </div>





    <?php endif; ?>





    <?php if ($pathway === 'Academic Path'): ?>


 <div class="mb-4">
        <h3 class="fw-bold text-primary">
            Your Academic Recommendations
        </h3>
        <p class="text-muted">
            These study options are ranked according to your
            interests and selected skills. Review the entry
            guidance before choosing a programme.
        </p>
    </div>

    <?php if (!empty($recommendedAcademic)): ?>

        <div class="row g-4">

            <?php foreach ($recommendedAcademic as $programme): ?>

                <div class="col-lg-6">
                    <div class="card h-100 shadow-sm border-0">

                        <div class="card-body p-4">

                            <div class="d-flex justify-content-between
                                        align-items-start gap-2 mb-3">

                                <span class="badge bg-primary">
                                    <?= htmlspecialchars(
                                        (string) ($programme['type'] ?? 'Study Option')
                                    ) ?>
                                </span>

                                <span class="badge bg-light text-primary
                                             border">
                                    <?= (int) ($programme['score'] ?? 0) ?>%
                                    Match
                                </span>

                            </div>

                            <h5 class="fw-bold mb-3">
                                <?= htmlspecialchars(
                                    (string) $programme['name']
                                ) ?>
                            </h5>

                            <p class="text-muted">
                                <?= htmlspecialchars(
                                    (string) ($programme['description'] ?? '')
                                ) ?>
                            </p>

                            <div class="mb-3">
                                <div class="small mb-2">
                                    <strong>Study level:</strong>
                                    <?= htmlspecialchars(
                                        (string) ($programme['level'] ?? 'Not specified')
                                    ) ?>
                                </div>

                                <div class="small mb-2">
                                    <strong>Duration:</strong>
                                    <?= htmlspecialchars(
                                        (string) ($programme['duration'] ?? 'Not specified')
                                    ) ?>
                                </div>
                            </div>

                            <div class="p-3 rounded bg-light mb-3">
                                <h6 class="fw-bold">
                                    Why this was recommended
                                </h6>

                                <p class="small mb-0">
                                    <?= htmlspecialchars(
                                        (string) ($programme['explanation'] ?? '')
                                    ) ?>
                                </p>
                            </div>

                            <div class="mb-3">
                                <h6 class="fw-bold">
                                    Entry guidance
                                </h6>

                                <p class="small text-muted mb-0">
                                    <?= htmlspecialchars(
                                        (string) ($programme['entry_guidance']
                                            ?? 'Confirm the entry requirements with your chosen institution or training provider.')
                                    ) ?>
                                </p>
                            </div>

                            <?php if (!empty($programme['next_steps'])
                                && is_array($programme['next_steps'])): ?>

                                <div>
                                    <h6 class="fw-bold">
                                        Recommended next steps
                                    </h6>

                                    <ul class="small text-muted mb-0">
                                        <?php foreach (
                                            $programme['next_steps'] as $step
                                        ): ?>

                                            <li class="mb-1">
                                                <?= htmlspecialchars(
                                                    (string) $step
                                                ) ?>
                                            </li>

                                        <?php endforeach; ?>
                                    </ul>
                                </div>

                            <?php endif; ?>

                        </div>

                    </div>
                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="alert alert-info">
            No academic recommendations are available yet.
            Please retake the assessment or check the academic
            knowledge base.
        </div>

    <?php endif; ?>

   
<div class="mt-4 d-flex flex-wrap gap-2">

    <a href="questionnaire.php"
       class="btn btn-outline-primary">
        Retake Assessment
    </a>

    <a href="history.php"
       class="btn btn-outline-primary">
        View Assessment History
    </a>

    <a href="../home.php"
       class="btn btn-primary">
        <i class="bi bi-house-door-fill me-1"></i>
        Back to Dashboard
    </a>

</div>




<?php elseif (!empty($recommendedCareers)): ?>





        <div class="row">





            <?php foreach ($recommendedCareers as $career): ?>





                <?php





                $careerName =



                    $career['name']



                    ?? 'Career Recommendation';





                $category =



                    $career['category']



                    ?? 'Career';





                $score =



                    $career['score']



                    ?? 0;





                $explanation =



                    $career['explanation']



                    ??



                    'This career was selected based on the information provided in your assessment.';





                if (is_array($category)) {



                    $displayCategory =



                        implode(



                            ", ",



                            $category



                        );



                } else {



                    $displayCategory =



                        $category;



                }



                $futureBenefits =



                    getFutureBenefits(



                        $careerName,



                        is_array($category)



                            ? ($category[0] ?? '')



                            : $category



                    );



                $nextSteps =



                    getNextSteps(



                        $careerName,



                        $userStatus



                    );





                $linkedinUrl =



                    "https://www.linkedin.com/jobs/search/?keywords="



                    . urlencode($careerName);





                $indeedUrl =



                    "https://uk.indeed.com/jobs?q="



                    . urlencode($careerName);



                ?>



                <div class="col-lg-6 mb-4">





                    <div class="card shadow border-0 h-100 recommendation-card">





                        <div class="card-body p-4">





                            <div class="mb-2">





                                <span class="badge bg-primary">



                                    <?php



                                    echo htmlspecialchars(



                                        $displayCategory



                                    );



                                    ?>



                                </span>





                            </div>



                            <h3 class="fw-bold text-primary mb-3">





                                <?php



                                echo htmlspecialchars(



                                    $careerName



                                );



                                ?>





                            </h3>



                            <div class="mb-4">





                                <div class="d-flex justify-content-between">





                                    <span class="text-muted">



                                        Match Score



                                    </span>





                                    <strong class="text-success">



                                        <?php



                                        echo (int)$score;



                                        ?>%



                                    </strong>





                                </div>





                                <div

                                    class="progress mt-2"

                                    style="height: 8px;"

                                >





                                    <div

                                        class="progress-bar bg-success"

                                        role="progressbar"

                                        style="width: <?php echo min(100, (int)$score); ?>%;"

                                        aria-valuenow="<?php echo (int)$score; ?>"

                                        aria-valuemin="0"

                                        aria-valuemax="100"

                                    ></div>





                                </div>





                            </div>



                            <div class="mb-4">





                                <h5 class="fw-bold">



                                    Why this was recommended



                                </h5>





                                <p class="text-muted mb-0">



                                    <?php



                                    echo nl2br(



                                        htmlspecialchars(



                                            $explanation



                                        )



                                    );



                                    ?>



                                </p>





                            </div>





                            <div

                                class="future-benefits bg-light rounded p-3 mb-4"

                            >





                                <h5 class="fw-bold text-primary">



                                    How this can help your future



                                </h5>





                                <p class="mb-0">



                                    <?php



                                    echo htmlspecialchars(



                                        $futureBenefits



                                    );



                                    ?>



                                </p>





                            </div>





                            <div class="mb-4">





                                <h5 class="fw-bold">



                                    Recommended next steps



                                </h5>





                                <ul class="mb-0">





                                    <?php foreach ($nextSteps as $step): ?>





                                        <li class="mb-2">



                                            <?php



                                            echo htmlspecialchars(



                                                $step



                                            );



                                            ?>



                                        </li>





                                    <?php endforeach; ?>





                                </ul>





                            </div>







                            <!-- Job Opportunities -->



                            <div class="border-top pt-4 no-print">





                                <h5 class="fw-bold mb-2">



                                    Explore Job Opportunities



                                </h5>





                                <p class="text-muted small">



                                    Search for current opportunities related



                                    to this recommendation on external



                                    employment platforms.



                                </p>





                                <div class="d-flex flex-wrap gap-2">





                                    <!-- LinkedIn -->



                                    <a

                                        href="<?php echo htmlspecialchars($linkedinUrl); ?>"

                                        target="_blank"

                                        rel="noopener noreferrer"

                                        class="btn btn-primary"

                                    >



                                        Search LinkedIn Jobs



                                    </a>





                                    <!-- Indeed -->



                                    <a

                                        href="<?php echo htmlspecialchars($indeedUrl); ?>"

                                        target="_blank"

                                        rel="noopener noreferrer"

                                        class="btn btn-outline-dark"

                                    >



                                        Search Indeed Jobs



                                    </a>





                                </div>





                            </div>





                        </div>





                    </div>





                </div>





            <?php endforeach; ?>





        </div>



        <div class="text-center mt-4 mb-5 no-print">

            
<button type="button"
        onclick="window.print()"
        class="btn btn-outline-secondary">
    Print / Save Report
</button>

            <a

                href="questionnaire.php"

                class="btn btn-outline-primary me-2 mb-2"

            >


                Retake Assessment



            </a>





            <a

                href="../home.php"

                class="btn btn-primary mb-2"

            >
                Go to My Dashboard



            </a>

        </div>

        <?php else: ?>

        <div class="row justify-content-center">

            <div class="col-lg-8">

                <div class="alert alert-warning text-center shadow-sm">


                    <h5 class="fw-bold">



                        No Strong Career Match Found



                    </h5>





                    <p class="mb-0">



                        Your assessment did not produce a strong



                        enough career match. You may return to the



                        assessment and review your responses.

                    </p>


                </div>


                <div class="text-center mt-3 no-print">

                    <button

                        type="button"

                        onclick="window.print();"

                        class="btn btn-outline-secondary me-2"

                    >

                        Print Recommendation

                    </button>

                    <a

                        href="questionnaire.php"

                        class="btn btn-outline-primary me-2"

                    >

                        Retake Assessment

                    </a>


                    <a

                        href="../home.php"

                        class="btn btn-primary"

                    >

                        Go to My Dashboard

                    </a>

                </div>

            </div>

        </div>


    <?php endif; ?>

</div>

</body>
</html>