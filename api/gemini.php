<?php

require_once __DIR__ . "/../includes/config.php";



function callGemini($prompt)
{
    $url =
        "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key="
        . GEMINI_API_KEY;

    $data = [
        "contents" => [[
            "parts" => [[
                "text" => $prompt
            ]]
        ]]
    ];

    $options = [
        "http" => [
            "header" =>
                "Content-Type: application/json\r\n",

            "method" => "POST",

            "content" =>
                json_encode($data),

            "ignore_errors" => true,

            "timeout" => 30
        ]
    ];

    $context =
        stream_context_create($options);

    try {
        $response = @file_get_contents($url, false, $context);
    } catch (Throwable $e) {
        error_log('Gemini API request failed: ' . $e->getMessage());
        return false;
    }

    if ($response === false) {
        return false;
    }

    $result =
        json_decode(
            $response,
            true
        );

    return
        $result['candidates'][0]['content']['parts'][0]['text']
        ?? false;
}


/*
|--------------------------------------------------------------------------
| Generate Personalised Career Explanation
|--------------------------------------------------------------------------
*/

function generateCareerExplanation(
    $careerName,
    $userData,
    $ruleExplanation,
    $aiProfile,
    $careerDescription = ''
) {

    $pathway =
        $userData['pathway'] ?? 'Career Path';

    $course =
        $userData['course'] ?? '';

    $level =
        $userData['level'] ?? '';

    $interests =
        $userData['interest'] ?? [];

    $skill =
        $userData['skill'] ?? '';

    $environment =
        $userData['environment'] ?? '';

    $goals =
        $userData['goal'] ?? [];

    $activities =
        $userData['activities'] ?? '';

    $careerInterest =
        $userData['career_interest'] ?? '';

    $challenges =
        $userData['challenges'] ?? '';


    /*
    |--------------------------------------------------------------------------
    | AI Behaviour Profile
    |--------------------------------------------------------------------------
    */

    $confidence =
        $aiProfile['confidence'] ?? 'Medium';

    $motivation =
        $aiProfile['motivation'] ?? 'Medium';

    $technical =
        $aiProfile['technical'] ?? 50;

    $creativity =
        $aiProfile['creativity'] ?? 50;

    $leadership =
        $aiProfile['leadership'] ?? 50;

    $communication =
        $aiProfile['communication'] ?? 50;

    $problemSolving =
        $aiProfile['problem_solving'] ?? 50;


    /*
    |--------------------------------------------------------------------------
    | Gemini Prompt
    |--------------------------------------------------------------------------
    */

    $prompt = <<<PROMPT

You are an AI-supported career guidance assistant within a student
career recommendation system.

The system has already selected the recommendation using structured
assessment information and predefined matching rules.

Your role is to explain the recommendation clearly and personally.
Do not replace the system's recommendation with a different career.

Selected Pathway:
$pathway

Recommended Career:
$careerName

Knowledge Base Career Description (provided by the Knowledge Base Administrator):
$careerDescription

Student Information:
Course: $course
Level: $level

Selected Interests:
PROMPT;

    $prompt .=
        "\n" .
        implode(", ", $interests);

    $prompt .= <<<PROMPT


Strongest Selected Skill:
$skill

Preferred Working Environment:
$environment

Career Goals:
PROMPT;

    $prompt .=
        "\n" .
        implode(", ", $goals);

    $prompt .= <<<PROMPT


Student's Written Responses

Activities:
$activities

Career Interest:
$careerInterest

Challenges:
$challenges


AI-Supported Behavioural Analysis

Confidence:
$confidence

Motivation:
$motivation

Technical Score:
$technical/100

Creativity Score:
$creativity/100

Leadership Score:
$leadership/100

Communication Score:
$communication/100

Problem-Solving Score:
$problemSolving/100


Rule-Based Recommendation Reason:

$ruleExplanation


Instructions

1. Explain why the recommended career is relevant to this student.

2. Use the student's written responses where they provide useful
   evidence, especially their activities, career interests and goals.

3. Connect the explanation to the student's selected skills,
   interests and preferred working environment.

4. Mention relevant strengths shown by the assessment.

5. If the student's challenges are relevant, acknowledge them
   constructively without making negative psychological claims.

6. Explain how the recommended career could support the student's
   future development.

7. Do not guarantee employment, salary, promotion or career success.

8. Do not claim that the recommendation is professionally or
   psychologically definitive.

9. Do not simply repeat the questionnaire answers.

10. Use the Knowledge Base career description as the authoritative
    source for what this career involves.

11. Do not invent duties, qualifications, salary information or career
    facts that are not supported by the Knowledge Base description.

12. Do not introduce a different career or change the selected career.

13. Keep the explanation professional, clear and encouraging.

14. Keep the response below 120 words.

Return only the explanation text.
PROMPT;


    /*
    |--------------------------------------------------------------------------
    | Call Gemini
    |--------------------------------------------------------------------------
    */

    $response =
        callGemini($prompt);


    /*
    |--------------------------------------------------------------------------
    | Safe Fallback
    |--------------------------------------------------------------------------
    */

    if ($response === false || trim($response) === '') {

        return $ruleExplanation;

    }


    return trim($response);
}


/*
|--------------------------------------------------------------------------
| Analyse User Profile
|--------------------------------------------------------------------------
*/

function analyzeUserProfile($userData)
{

    $activities =
        $userData['activities'] ?? '';

    $careerInterest =
        $userData['career_interest'] ?? '';

    $challenges =
        $userData['challenges'] ?? '';

    $pathway =
        $userData['pathway'] ?? 'Career Path';


    /*
    |--------------------------------------------------------------------------
    | Profile Analysis Prompt
    |--------------------------------------------------------------------------
    */

    $prompt = <<<PROMPT

You are an AI-supported career recommendation assistant.

Analyse the student's written assessment responses to identify
assessment-relevant characteristics that can support a career
recommendation.

The system uses predefined recommendation rules as the main
decision mechanism. Your analysis is supplementary and must not
be treated as a professional psychological diagnosis.

Selected Pathway:
$pathway

Student Activities:
$activities

Student Career Interest:
$careerInterest

Student Challenges:
$challenges


Assess the written responses in relation to:

- motivation toward career development
- confidence expressed in the responses
- technical aptitude where supported
- creativity where supported
- leadership potential where supported
- communication ability where supported
- problem-solving ability where supported

Do not diagnose the student.

Do not make medical or psychological claims.

Do not assume characteristics that are not reasonably supported
by the written responses.

Scores must be between 0 and 100.

Return ONLY valid JSON using this structure:

{
    "confidence": "High|Medium|Low",
    "motivation": "High|Medium|Low",

    "technical": 0,
    "creativity": 0,
    "leadership": 0,
    "communication": 0,
    "problem_solving": 0,

    "strengths": [
        "",
        "",
        ""
    ],

    "development_areas": [
        "",
        "",
        ""
    ],

    "recommended_careers": [
        "",
        "",
        ""
    ],

    "reasoning": ""
}

Important:

- Return only JSON.
- Do not include markdown.
- Do not include explanations outside the JSON.
- Scores must be numerical values from 0 to 100.
- Keep the analysis focused on career-related evidence.
- Do not diagnose personality, emotional or medical conditions.
PROMPT;


    /*
    |--------------------------------------------------------------------------
    | Call Gemini
    |--------------------------------------------------------------------------
    */

    $response =
        callGemini($prompt);


    /*
    |--------------------------------------------------------------------------
    | Gemini Failure
    |--------------------------------------------------------------------------
    */

    if ($response === false || trim($response) === '') {

        return [];

    }


    /*
    |--------------------------------------------------------------------------
    | Clean Possible Markdown Wrapping
    |--------------------------------------------------------------------------
    |
    | Gemini is instructed to return JSON only. However, if it still
    | returns a fenced JSON block, remove the fences before decoding.
    |
    */

    $response =
        trim($response);

    $response =
        preg_replace(
            '/^```(?:json)?\s*/i',
            '',
            $response
        );

    $response =
        preg_replace(
            '/\s*```$/',
            '',
            $response
        );

    $response =
        trim($response);


    /*
    |--------------------------------------------------------------------------
    | Decode JSON
    |--------------------------------------------------------------------------
    */

    $profile =
        json_decode(
            $response,
            true
        );


    /*
    |--------------------------------------------------------------------------
    | Validate JSON
    |--------------------------------------------------------------------------
    */

    if (
        !is_array($profile)
    ) {

        return [];

    }


    /*
    |--------------------------------------------------------------------------
    | Ensure Required Fields Exist
    |--------------------------------------------------------------------------
    */

    $profile['confidence'] =
        $profile['confidence']
        ?? 'Medium';

    $profile['motivation'] =
        $profile['motivation']
        ?? 'Medium';

    $profile['technical'] =
        isset($profile['technical'])
        ? (int)$profile['technical']
        : 50;

    $profile['creativity'] =
        isset($profile['creativity'])
        ? (int)$profile['creativity']
        : 50;

    $profile['leadership'] =
        isset($profile['leadership'])
        ? (int)$profile['leadership']
        : 50;

    $profile['communication'] =
        isset($profile['communication'])
        ? (int)$profile['communication']
        : 50;

    $profile['problem_solving'] =
        isset($profile['problem_solving'])
        ? (int)$profile['problem_solving']
        : 50;

    $profile['recommended_careers'] =
        isset($profile['recommended_careers'])
        && is_array($profile['recommended_careers'])
            ? $profile['recommended_careers']
            : [];


    /*
    |--------------------------------------------------------------------------
    | Keep Scores Within Valid Range
    |--------------------------------------------------------------------------
    */

    $scoreFields = [
        'technical',
        'creativity',
        'leadership',
        'communication',
        'problem_solving'
    ];

    foreach ($scoreFields as $field) {

        $profile[$field] =
            max(
                0,
                min(
                    100,
                    (int)$profile[$field]
                )
            );

    }


    return $profile;
}

?>