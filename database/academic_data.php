<?php

/**
 * Academic programme dataset for the Career Recommendation System.
 *
 * This dataset supports academic pathway matching without requiring
 * a separate knowledge-base management dashboard.
 *
 * Entry requirements and programme availability vary by institution.
 */

return [

    [
        'name' => 'BSc Computer Science',
        'type' => 'University Degree',
        'level' => 'Undergraduate',
        'duration' => 'Typically 3–4 years',
        'category' => ['Technology', 'Computing'],
        'interests' => ['Technology', 'Problem Solving', 'Innovation'],
        'skills' => ['Analytical Thinking', 'Problem Solving', 'Programming'],
        'description' => 'Develops foundations in programming, algorithms, computer systems, software development and computing theory.',
        'entry_guidance' => 'Check the institution’s mathematics, computing and general entry requirements.',
        'next_steps' => [
            'Compare accredited computer science degree programmes.',
            'Review module options and practical project opportunities.',
            'Check the institution’s entry requirements and application deadlines.'
        ]
    ],

    [
        'name' => 'BSc Software Engineering',
        'type' => 'University Degree',
        'level' => 'Undergraduate',
        'duration' => 'Typically 3–4 years',
        'category' => ['Technology', 'Computing'],
        'interests' => ['Technology', 'Software Development', 'Problem Solving'],
        'skills' => ['Analytical Thinking', 'Problem Solving', 'Programming'],
        'description' => 'Focuses on designing, building, testing and maintaining reliable software systems.',
        'entry_guidance' => 'Review the institution’s mathematics, computing and general admission criteria.',
        'next_steps' => [
            'Compare software engineering course modules.',
            'Explore opportunities for software projects and industry placements.',
            'Check application requirements with the chosen institution.'
        ]
    ],

    [
        'name' => 'BSc Data Science',
        'type' => 'University Degree',
        'level' => 'Undergraduate',
        'duration' => 'Typically 3–4 years',
        'category' => ['Technology', 'Data', 'Analytics'],
        'interests' => ['Technology', 'Data Analysis', 'Research'],
        'skills' => ['Analytical Thinking', 'Mathematics', 'Problem Solving'],
        'description' => 'Combines statistics, programming and data analysis to extract insights from datasets.',
        'entry_guidance' => 'Check mathematics, statistics and other subject prerequisites.',
        'next_steps' => [
            'Review statistics, Python and database modules.',
            'Practise data analysis using sample datasets.',
            'Compare course prerequisites and available placements.'
        ]
    ],

    [
        'name' => 'BSc Cyber Security',
        'type' => 'University Degree',
        'level' => 'Undergraduate',
        'duration' => 'Typically 3–4 years',
        'category' => ['Technology', 'Cyber Security'],
        'interests' => ['Technology', 'Security', 'Problem Solving'],
        'skills' => ['Analytical Thinking', 'Problem Solving', 'Attention to Detail'],
        'description' => 'Covers information security, networks, risk management and methods for protecting digital systems.',
        'entry_guidance' => 'Check the institution’s subject requirements and any recommended technical preparation.',
        'next_steps' => [
            'Compare networking and security modules.',
            'Explore ethical and legal aspects of cyber security.',
            'Review relevant professional certification pathways.'
        ]
    ],

    [
        'name' => 'BSc Information Technology',
        'type' => 'University Degree',
        'level' => 'Undergraduate',
        'duration' => 'Typically 3–4 years',
        'category' => ['Technology', 'Computing'],
        'interests' => ['Technology', 'Business', 'Digital Systems'],
        'skills' => ['Analytical Thinking', 'Problem Solving', 'Communication'],
        'description' => 'Explores computing infrastructure, databases, networks, information systems and technology support.',
        'entry_guidance' => 'Check general university admission criteria and any course-specific prerequisites.',
        'next_steps' => [
            'Compare modules in databases, networks and information systems.',
            'Identify practical lab and placement opportunities.',
            'Check entry requirements with the institution.'
        ]
    ],

    [
        'name' => 'BSc Business Management',
        'type' => 'University Degree',
        'level' => 'Undergraduate',
        'duration' => 'Typically 3–4 years',
        'category' => ['Business', 'Management'],
        'interests' => ['Business', 'Leadership', 'Entrepreneurship'],
        'skills' => ['Communication', 'Leadership', 'Analytical Thinking'],
        'description' => 'Develops knowledge of organisational management, strategy, operations, leadership and business decision-making.',
        'entry_guidance' => 'Review general admission criteria and any required subjects.',
        'next_steps' => [
            'Compare management, strategy and operations modules.',
            'Explore placement and business project options.',
            'Check entry requirements and course accreditation.'
        ]
    ],

    [
        'name' => 'BSc Accounting and Finance',
        'type' => 'University Degree',
        'level' => 'Undergraduate',
        'duration' => 'Typically 3–4 years',
        'category' => ['Finance', 'Business'],
        'interests' => ['Finance', 'Business', 'Numerical Analysis'],
        'skills' => ['Analytical Thinking', 'Mathematics', 'Attention to Detail'],
        'description' => 'Covers financial reporting, accounting principles, financial analysis and business finance.',
        'entry_guidance' => 'Check course-specific mathematics requirements and whether professional exemptions are available.',
        'next_steps' => [
            'Review accounting and finance module options.',
            'Compare professional qualification recognition where relevant.',
            'Check entry requirements and placement opportunities.'
        ]
    ],

    [
        'name' => 'BSc Psychology',
        'type' => 'University Degree',
        'level' => 'Undergraduate',
        'duration' => 'Typically 3–4 years',
        'category' => ['Psychology', 'Social Sciences'],
        'interests' => ['Human Behaviour', 'Research', 'People'],
        'skills' => ['Analytical Thinking', 'Communication', 'Research'],
        'description' => 'Studies human behaviour, cognition, research methods and psychological theories.',
        'entry_guidance' => 'Check subject requirements and whether professional accreditation is offered.',
        'next_steps' => [
            'Review research methods and statistics modules.',
            'Check whether the course supports your intended professional route.',
            'Explore relevant volunteering or research experience.'
        ]
    ],

    [
        'name' => 'BSc Nursing',
        'type' => 'University Degree',
        'level' => 'Undergraduate',
        'duration' => 'Varies by country and programme',
        'category' => ['Healthcare', 'Health Sciences'],
        'interests' => ['Healthcare', 'Helping People', 'Science'],
        'skills' => ['Communication', 'Teamwork', 'Attention to Detail'],
        'description' => 'Combines healthcare theory with supervised clinical learning to prepare students for nursing practice.',
        'entry_guidance' => 'Check approved programme status, clinical placement conditions, health checks and professional registration requirements.',
        'next_steps' => [
            'Review approved nursing programmes in your intended country.',
            'Check academic and placement requirements.',
            'Confirm professional registration requirements with the relevant regulator.'
        ]
    ],

    [
        'name' => 'BSc Education Studies',
        'type' => 'University Degree',
        'level' => 'Undergraduate',
        'duration' => 'Typically 3–4 years',
        'category' => ['Education', 'Social Sciences'],
        'interests' => ['Education', 'Teaching', 'Helping People'],
        'skills' => ['Communication', 'Leadership', 'Organisation'],
        'description' => 'Examines teaching and learning, educational policy, learner development and education systems.',
        'entry_guidance' => 'Check whether the course is an academic education degree or a professional teacher-training qualification.',
        'next_steps' => [
            'Compare education modules and practical experience options.',
            'Check requirements for your intended teaching role.',
            'Explore postgraduate teacher-training routes if needed.'
        ]
    ],

    [
        'name' => 'BSc Environmental Science',
        'type' => 'University Degree',
        'level' => 'Undergraduate',
        'duration' => 'Typically 3–4 years',
        'category' => ['Environment', 'Science'],
        'interests' => ['Environment', 'Research', 'Sustainability'],
        'skills' => ['Analytical Thinking', 'Research', 'Problem Solving'],
        'description' => 'Studies environmental systems, sustainability, pollution and the scientific assessment of environmental challenges.',
        'entry_guidance' => 'Review science subject requirements and any fieldwork expectations.',
        'next_steps' => [
            'Compare ecology, climate and sustainability modules.',
            'Explore fieldwork and research opportunities.',
            'Check subject prerequisites with the institution.'
        ]
    ],

    [
        'name' => 'MSc Computer Science',
        'type' => 'Postgraduate Degree',
        'level' => 'Postgraduate',
        'duration' => 'Typically 1–2 years',
        'category' => ['Technology', 'Computing'],
        'interests' => ['Technology', 'Research', 'Innovation'],
        'skills' => ['Analytical Thinking', 'Problem Solving', 'Programming'],
        'description' => 'Provides advanced study in computing, software systems, algorithms and specialist technical areas.',
        'entry_guidance' => 'Usually requires a relevant undergraduate degree or accepted equivalent; verify each university’s criteria.',
        'next_steps' => [
            'Compare specialist modules and dissertation options.',
            'Check degree classification and prerequisite requirements.',
            'Review tuition fees, funding and application deadlines.'
        ]
    ],

    [
        'name' => 'MSc Data Science',
        'type' => 'Postgraduate Degree',
        'level' => 'Postgraduate',
        'duration' => 'Typically 1–2 years',
        'category' => ['Technology', 'Data', 'Analytics'],
        'interests' => ['Data Analysis', 'Research', 'Technology'],
        'skills' => ['Analytical Thinking', 'Mathematics', 'Programming'],
        'description' => 'Develops advanced capability in statistical modelling, data engineering, machine learning and analytical methods.',
        'entry_guidance' => 'Check accepted undergraduate backgrounds and required mathematics or programming knowledge.',
        'next_steps' => [
            'Review statistics, machine learning and data engineering modules.',
            'Compare dissertation and industry project options.',
            'Check academic entry criteria and funding opportunities.'
        ]
    ],

    [
        'name' => 'MSc Artificial Intelligence',
        'type' => 'Postgraduate Degree',
        'level' => 'Postgraduate',
        'duration' => 'Typically 1–2 years',
        'category' => ['Technology', 'Artificial Intelligence'],
        'interests' => ['Technology', 'Innovation', 'Research'],
        'skills' => ['Analytical Thinking', 'Programming', 'Mathematics'],
        'description' => 'Explores AI methods such as machine learning, intelligent systems and applied AI research.',
        'entry_guidance' => 'Check whether the programme expects prior programming, mathematics or computing study.',
        'next_steps' => [
            'Compare AI modules and research specialisms.',
            'Review programming and mathematics prerequisites.',
            'Explore project opportunities and relevant funding.'
        ]
    ],

    [
        'name' => 'MSc Project Management',
        'type' => 'Postgraduate Degree',
        'level' => 'Postgraduate',
        'duration' => 'Typically 1–2 years',
        'category' => ['Business', 'Management', 'Project Management'],
        'interests' => ['Leadership', 'Business', 'Planning'],
        'skills' => ['Organisation', 'Communication', 'Leadership'],
        'description' => 'Covers project planning, delivery, risk, resources, governance and stakeholder management.',
        'entry_guidance' => 'Check academic entry criteria and whether professional experience is recommended.',
        'next_steps' => [
            'Compare project delivery and risk management modules.',
            'Check whether the course aligns with relevant professional certifications.',
            'Review entry requirements and assessment methods.'
        ]
    ],

    [
        'name' => 'MSc Cyber Security',
        'type' => 'Postgraduate Degree',
        'level' => 'Postgraduate',
        'duration' => 'Typically 1–2 years',
        'category' => ['Technology', 'Cyber Security'],
        'interests' => ['Technology', 'Security', 'Research'],
        'skills' => ['Analytical Thinking', 'Problem Solving', 'Technical Skills'],
        'description' => 'Provides advanced study in security architecture, cyber risk, digital forensics and defensive security.',
        'entry_guidance' => 'Check accepted degrees and any expected networking, systems or security knowledge.',
        'next_steps' => [
            'Review technical prerequisites and specialist modules.',
            'Compare practical lab and research opportunities.',
            'Check programme recognition and admission criteria.'
        ]
    ],

    [
        'name' => 'Diploma in Software Development',
        'type' => 'Diploma',
        'level' => 'Foundation or Professional',
        'duration' => 'Varies by provider',
        'category' => ['Technology', 'Computing'],
        'interests' => ['Technology', 'Software Development', 'Problem Solving'],
        'skills' => ['Programming', 'Analytical Thinking', 'Problem Solving'],
        'description' => 'Builds practical skills in programming, software design, testing and application development.',
        'entry_guidance' => 'Check the qualification level, awarding body, prerequisites and progression opportunities.',
        'next_steps' => [
            'Compare course syllabuses and practical project work.',
            'Confirm the qualification is recognised by relevant employers or institutions.',
            'Check whether it supports progression to a higher qualification.'
        ]
    ],

    [
        'name' => 'Diploma in Business Administration',
        'type' => 'Diploma',
        'level' => 'Foundation or Professional',
        'duration' => 'Varies by provider',
        'category' => ['Business', 'Management'],
        'interests' => ['Business', 'Organisation', 'Leadership'],
        'skills' => ['Communication', 'Organisation', 'Teamwork'],
        'description' => 'Develops practical understanding of business operations, administration, communication and office processes.',
        'entry_guidance' => 'Check the awarding body, qualification level and any required prior learning.',
        'next_steps' => [
            'Compare administration and business operations modules.',
            'Check recognition and progression routes.',
            'Review study format, cost and assessment methods.'
        ]
    ],

    [
        'name' => 'Diploma in Data Analytics',
        'type' => 'Diploma',
        'level' => 'Foundation or Professional',
        'duration' => 'Varies by provider',
        'category' => ['Technology', 'Data', 'Analytics'],
        'interests' => ['Data Analysis', 'Technology', 'Research'],
        'skills' => ['Analytical Thinking', 'Mathematics', 'Problem Solving'],
        'description' => 'Introduces data preparation, spreadsheet analysis, visualisation and analytical reporting.',
        'entry_guidance' => 'Check whether prior mathematics, spreadsheet or programming knowledge is expected.',
        'next_steps' => [
            'Review tools taught, such as spreadsheets, SQL or Python.',
            'Check the practical portfolio and assessment requirements.',
            'Confirm the qualification’s recognition and progression options.'
        ]
    ],

    [
        'name' => 'Certificate in Web Development',
        'type' => 'Certificate',
        'level' => 'Short Course or Professional',
        'duration' => 'Varies by provider',
        'category' => ['Technology', 'Computing'],
        'interests' => ['Technology', 'Web Development', 'Creativity'],
        'skills' => ['Programming', 'Problem Solving', 'Creativity'],
        'description' => 'Introduces web technologies and the creation of websites and web applications.',
        'entry_guidance' => 'Check whether the course is suitable for beginners and what tools or prerequisites are needed.',
        'next_steps' => [
            'Compare HTML, CSS, JavaScript and backend development coverage.',
            'Build a small portfolio project during study.',
            'Check certificate recognition and further learning options.'
        ]
    ],

    [
        'name' => 'Certificate in Data Analysis',
        'type' => 'Certificate',
        'level' => 'Short Course or Professional',
        'duration' => 'Varies by provider',
        'category' => ['Technology', 'Data', 'Analytics'],
        'interests' => ['Data Analysis', 'Business', 'Research'],
        'skills' => ['Analytical Thinking', 'Problem Solving', 'Attention to Detail'],
        'description' => 'Develops introductory skills in interpreting data, producing reports and communicating analytical findings.',
        'entry_guidance' => 'Check course prerequisites, assessment format and whether the certificate is formally recognised.',
        'next_steps' => [
            'Review the tools and practical exercises included.',
            'Complete a small analysis project to demonstrate learning.',
            'Compare progression to more advanced analytics training.'
        ]
    ],

    [
        'name' => 'Microsoft Azure Fundamentals Certification',
        'type' => 'Professional Certification',
        'level' => 'Entry-Level',
        'duration' => 'Preparation time varies',
        'category' => ['Technology', 'Cloud Computing'],
        'interests' => ['Technology', 'Cloud Computing', 'Innovation'],
        'skills' => ['Analytical Thinking', 'Problem Solving', 'Technical Skills'],
        'description' => 'Introduces cloud computing concepts and core Azure services, workloads, security and pricing.',
        'entry_guidance' => 'Check the current certification name, exam format and official provider requirements before booking.',
        'next_steps' => [
            'Review the current official exam skills outline.',
            'Use introductory cloud learning materials and practice exercises.',
            'Confirm exam cost, availability and certification status.'
        ]
    ],

    [
        'name' => 'PRINCE2 Project Management Certification',
        'type' => 'Professional Certification',
        'level' => 'Foundation or Practitioner',
        'duration' => 'Varies by level and preparation',
        'category' => ['Business', 'Management', 'Project Management'],
        'interests' => ['Leadership', 'Planning', 'Business'],
        'skills' => ['Organisation', 'Communication', 'Problem Solving'],
        'description' => 'Provides structured project management knowledge for planning, directing and controlling projects.',
        'entry_guidance' => 'Check the current syllabus, exam arrangements and any prerequisites for the selected level.',
        'next_steps' => [
            'Choose the appropriate certification level.',
            'Review the official syllabus and sample questions.',
            'Compare accredited training options and exam fees.'
        ]
    ]

];
