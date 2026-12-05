<?php
// ZEST SSD - About Us
// Our Mission, Vision, and Impact on Education in South Sudan

session_start();
require_once 'config/config.php';

// Fix: Use the correct database connection function
try {
    $db = getDBConnection(); // Use the function from config.php
} catch (Exception $e) {
    error_log("About page DB connection error: " . $e->getMessage());
    $db = null;
}

// Check if user is logged in
$isLoggedIn = isset($_SESSION['user_id']);

// Initialize default stats
$studentsReached = 25000;
$resourcesAvailable = 5000;
$partnerSchools = 85;
$communitiesReached = 12;

// Fetch impact statistics with error handling
if ($db) {
    try {
        // Students reached
        $studentsStmt = $db->prepare("SELECT COUNT(DISTINCT user_id) as total FROM user_activity WHERE activity_type = 'resource_access'");
        $studentsStmt->execute();
        $result = $studentsStmt->fetch(PDO::FETCH_ASSOC);
        $studentsReached = ($result && $result['total'] > 0) ? $result['total'] : 25000;
    } catch (Exception $e) {
        error_log("About page students stat error: " . $e->getMessage());
        $studentsReached = 25000;
    }

    try {
        // Resources available
        $resourcesStmt = $db->prepare("
            SELECT 
                (SELECT COALESCE(COUNT(*), 0) FROM primary8_resources WHERE status = 'published') +
                (SELECT COALESCE(COUNT(*), 0) FROM secondary_resources WHERE status = 'published') +
                (SELECT COALESCE(COUNT(*), 0) FROM resources WHERE status = 'published') as total
        ");
        $resourcesStmt->execute();
        $result = $resourcesStmt->fetch(PDO::FETCH_ASSOC);
        $resourcesAvailable = ($result && $result['total'] > 0) ? $result['total'] : 5000;
    } catch (Exception $e) {
        error_log("About page resources stat error: " . $e->getMessage());
        $resourcesAvailable = 5000;
    }

    try {
        // Check if partner_schools table exists
        $tableCheck = $db->query("SHOW TABLES LIKE 'partner_schools'");
        if ($tableCheck->rowCount() > 0) {
            $schoolsStmt = $db->prepare("SELECT COUNT(*) as total FROM partner_schools WHERE status = 'active'");
            $schoolsStmt->execute();
            $result = $schoolsStmt->fetch(PDO::FETCH_ASSOC);
            $partnerSchools = ($result && $result['total'] > 0) ? $result['total'] : 85;
        }
    } catch (Exception $e) {
        error_log("About page schools stat error: " . $e->getMessage());
        $partnerSchools = 85;
    }

    try {
        if ($db && isset($tableCheck) && $tableCheck->rowCount() > 0) {
            $communitiesStmt = $db->prepare("SELECT COUNT(DISTINCT region) as total FROM partner_schools");
            $communitiesStmt->execute();
            $result = $communitiesStmt->fetch(PDO::FETCH_ASSOC);
            $communitiesReached = ($result && $result['total'] > 0) ? $result['total'] : 12;
        }
    } catch (Exception $e) {
        error_log("About page communities stat error: " . $e->getMessage());
        $communitiesReached = 12;
    }
}

// Core values
$coreValues = [
    [
        'icon' => 'fa-heart',
        'title' => 'Equity',
        'description' => 'Every child in South Sudan deserves access to quality education, regardless of where they live or their family\'s circumstances.'
    ],
    [
        'icon' => 'fa-handshake',
        'title' => 'Community',
        'description' => 'We believe in the power of communities working together to support their children\'s education and future.'
    ],
    [
        'icon' => 'fa-lightbulb',
        'title' => 'Innovation',
        'description' => 'We embrace creative solutions and technology to overcome the unique challenges of education in South Sudan.'
    ],
    [
        'icon' => 'fa-leaf',
        'title' => 'Sustainability',
        'description' => 'We build systems that can last, training local teachers and creating resources that communities can maintain.'
    ],
    [
        'icon' => 'fa-hand-holding-heart',
        'title' => 'Respect',
        'description' => 'We honor the diverse cultures, languages, and traditions of South Sudan in all our educational content.'
    ],
    [
        'icon' => 'fa-star',
        'title' => 'Excellence',
        'description' => 'We strive for the highest quality in every resource we create and every program we run.'
    ]
];

// Milestones
$milestones = [
    [
        'year' => '2020',
        'title' => 'The Beginning',
        'description' => 'Dr. Akot Deng and Nyibol Ajak founded ZEST SSD with a vision to bring digital learning to every South Sudanese child.'
    ],
    [
        'year' => '2021',
        'title' => 'First Team Members',
        'description' => 'We grew to 8 team members, including educators, technologists, and community coordinators.'
    ],
    [
        'year' => '2022',
        'title' => 'Pilot Launch',
        'description' => 'We launched in 10 schools across Juba, reaching 2,000 students with digital learning resources.'
    ],
    [
        'year' => '2023',
        'title' => 'Expansion',
        'description' => 'We expanded to 7 states, partnering with 50+ schools and reaching over 15,000 students.'
    ],
    [
        'year' => '2024',
        'title' => 'Today',
        'description' => '25+ team members, 85 partner schools, 5,000+ resources, and 25,000+ students reached across South Sudan.'
    ]
];

// Programs
$programs = [
    [
        'icon' => 'fa-book-open',
        'title' => 'Digital Library',
        'description' => 'Access thousands of textbooks, past papers, and learning materials aligned with the South Sudan national curriculum.',
        'color' => '#0F47AF'
    ],
    [
        'icon' => 'fa-video',
        'title' => 'Video Lessons',
        'description' => 'Expert teachers explain complex topics through engaging video lessons that students can watch anytime, anywhere.',
        'color' => '#078930'
    ],
    [
        'icon' => 'fa-chalkboard-teacher',
        'title' => 'Teacher Training',
        'description' => 'We train teachers to use technology effectively in their classrooms and create their own digital content.',
        'color' => '#DA121A'
    ],
    [
        'icon' => 'fa-mobile-alt',
        'title' => 'Offline Learning',
        'description' => 'Our content works without internet, making it accessible to students in even the most remote areas.',
        'color' => '#FCDD09'
    ],
    [
        'icon' => 'fa-users',
        'title' => 'Community Hubs',
        'description' => 'We establish learning centers where students can gather, access resources, and learn together.',
        'color' => '#0F47AF'
    ],
    [
        'icon' => 'fa-graduation-cap',
        'title' => 'Mentorship',
        'description' => 'We connect students with mentors who guide them in their educational journey and career planning.',
        'color' => '#078930'
    ]
];

// Partners
$partners = [
    ['name' => 'Ministry of General Education', 'type' => 'Government'],
    ['name' => 'UNESCO South Sudan', 'type' => 'International'],
    ['name' => 'University of Juba', 'type' => 'Academic'],
    ['name' => 'Bridge International', 'type' => 'NGO'],
    ['name' => 'War Child Holland', 'type' => 'NGO'],
    ['name' => 'UNICEF South Sudan', 'type' => 'International']
];

$currentYear = date('Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About Us - ZEST SSD | Transforming Education in South Sudan</title>
    <meta name="description" content="Learn about ZEST SSD's mission to transform education in South Sudan through technology, community engagement, and quality learning resources.">
    
    <!-- Preconnect for performance -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <!-- AOS Animation -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    
    <style>
        :root {
            --primary: #0F47AF;
            --secondary: #078930;
            --accent: #DA121A;
            --gold: #FCDD09;
            --gradient: linear-gradient(135deg, #0F47AF 0%, #078930 50%, #DA121A 100%);
        }

        body {
            font-family: 'Inter', sans-serif;
        }

        .gradient-text {
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .gradient-bg {
            background: var(--gradient);
        }

        .hover-scale {
            transition: transform 0.3s ease;
        }
        .hover-scale:hover {
            transform: scale(1.02);
        }

        .value-card {
            transition: all 0.3s ease;
        }
        .value-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 40px -15px rgba(15, 71, 175, 0.25);
        }

        .milestone-card {
            transition: all 0.3s ease;
        }
        .milestone-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px -15px rgba(7, 137, 48, 0.25);
        }

        .program-card {
            transition: all 0.3s ease;
        }
        .program-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px -15px rgba(218, 18, 26, 0.2);
        }

        .partner-logo {
            transition: all 0.3s ease;
            filter: grayscale(100%);
            opacity: 0.7;
        }
        .partner-logo:hover {
            filter: grayscale(0%);
            opacity: 1;
            transform: scale(1.05);
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fadeInUp {
            animation: fadeInUp 0.6s ease forwards;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-10px); }
        }
        .float {
            animation: float 3s ease-in-out infinite;
        }

        .timeline-line {
            position: absolute;
            left: 50%;
            transform: translateX(-50%);
            width: 4px;
            height: 100%;
            background: linear-gradient(to bottom, var(--primary), var(--secondary), var(--accent));
        }

        .timeline-dot {
            transition: all 0.3s ease;
        }
        .timeline-item:hover .timeline-dot {
            transform: scale(1.5);
            box-shadow: 0 0 20px rgba(15, 71, 175, 0.5);
        }
    </style>
</head>
<body class="bg-white text-gray-900 antialiased">
    <!-- Navigation -->
    <nav class="fixed top-0 left-0 right-0 z-50 bg-white/95 backdrop-blur-md border-b border-gray-200 shadow-sm" id="navbar">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <!-- Logo -->
                <a href="index.php" class="flex items-center gap-2">
                    <div class="w-10 h-10 gradient-bg rounded-lg flex items-center justify-center">
                        <i class="fas fa-graduation-cap text-white text-xl"></i>
                    </div>
                    <span class="text-xl font-bold gradient-text">ZEST SSD</span>
                </a>

                <!-- Navigation Links -->
                <div class="hidden md:flex items-center gap-8">
                    <a href="index.php" class="text-gray-700 hover:text-[#0F47AF] transition-colors">Home</a>
                    <a href="about.php" class="text-[#0F47AF] font-semibold">About</a>
                    <a href="team.php" class="text-gray-700 hover:text-[#0F47AF] transition-colors">Our Team</a>
                    <a href="impact.php" class="text-gray-700 hover:text-[#0F47AF] transition-colors">Impact</a>
                    <a href="contact.php" class="text-gray-700 hover:text-[#0F47AF] transition-colors">Contact</a>
                </div>

                <!-- Right Side Navigation -->
                <div class="flex items-center gap-4">
                    <?php if ($isLoggedIn): ?>
                        <a href="dashboard.php" class="px-4 py-2 border border-gray-300 rounded-full hover:border-[#0F47AF] hover:text-[#0F47AF] transition-all">
                            Dashboard
                        </a>
                    <?php else: ?>
                        <a href="login.php" class="px-4 py-2 border border-gray-300 rounded-full hover:border-[#0F47AF] hover:text-[#0F47AF] transition-all">
                            Log In
                        </a>
                        <a href="signup.php" class="px-4 py-2 gradient-bg text-white rounded-full hover:shadow-lg transition-all hover-scale">
                            Join Us
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>

    <!-- Spacer for fixed navbar -->
    <div class="h-16"></div>

    <!-- Hero Section -->
    <section class="relative py-24 overflow-hidden">
        <div class="absolute inset-0 bg-gradient-to-br from-blue-50 via-white to-green-50 opacity-70"></div>
        
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
            <div class="text-center">
                <div class="inline-flex items-center gap-2 bg-white/80 backdrop-blur-sm px-4 py-2 rounded-full mb-6 border border-gray-200">
                    <i class="fas fa-info-circle text-[#0F47AF]"></i>
                    <span class="text-sm font-medium">Our story and mission</span>
                </div>
                
                <h1 class="text-4xl md:text-5xl lg:text-6xl font-bold mb-6 animate-fadeInUp">
                    Building the Future of <br>
                    <span class="gradient-text">Education in South Sudan</span>
                </h1>
                
                <p class="text-xl text-gray-600 mb-8 max-w-3xl mx-auto animate-fadeInUp" style="animation-delay: 0.2s">
                    ZEST SSD is a community of educators, technologists, and leaders working together 
                    to ensure every child in South Sudan has access to quality learning resources.
                </p>
                
                <div class="flex flex-wrap gap-4 justify-center animate-fadeInUp" style="animation-delay: 0.3s">
                    <a href="#mission" class="px-8 py-3 gradient-bg text-white font-semibold rounded-full hover:shadow-lg transition-all hover-scale">
                        Our Mission
                    </a>
                    <a href="#impact" class="px-8 py-3 border-2 border-[#0F47AF] text-[#0F47AF] font-semibold rounded-full hover:bg-[#0F47AF] hover:text-white transition-all">
                        See Our Impact
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- Impact Stats -->
    <section id="impact" class="py-16 gradient-bg text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-2 md:grid-cols-4 gap-8">
                <div class="text-center" data-aos="fade-up">
                    <div class="text-4xl md:text-5xl font-bold mb-2"><?php echo number_format($studentsReached); ?>+</div>
                    <div class="text-blue-100 text-lg">Students Reached</div>
                </div>
                <div class="text-center" data-aos="fade-up" data-aos-delay="100">
                    <div class="text-4xl md:text-5xl font-bold mb-2"><?php echo number_format($resourcesAvailable); ?>+</div>
                    <div class="text-blue-100 text-lg">Learning Resources</div>
                </div>
                <div class="text-center" data-aos="fade-up" data-aos-delay="200">
                    <div class="text-4xl md:text-5xl font-bold mb-2"><?php echo $partnerSchools; ?></div>
                    <div class="text-blue-100 text-lg">Partner Schools</div>
                </div>
                <div class="text-center" data-aos="fade-up" data-aos-delay="300">
                    <div class="text-4xl md:text-5xl font-bold mb-2"><?php echo $communitiesReached; ?></div>
                    <div class="text-blue-100 text-lg">Communities</div>
                </div>
            </div>
        </div>
    </section>

    <!-- Mission & Vision -->
    <section id="mission" class="py-20 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid md:grid-cols-2 gap-12 items-center">
                <div data-aos="fade-right">
                    <div class="w-20 h-20 gradient-bg rounded-2xl flex items-center justify-center text-white text-3xl mb-6">
                        <i class="fas fa-bullseye"></i>
                    </div>
                    <h2 class="text-3xl md:text-4xl font-bold mb-6">
                        Our <span class="gradient-text">Mission</span>
                    </h2>
                    <p class="text-lg text-gray-700 mb-6 leading-relaxed">
                        To ensure every child in South Sudan has access to quality educational resources 
                        that inspire learning, build skills, and create opportunities for a brighter future.
                    </p>
                    <p class="text-lg text-gray-700 leading-relaxed">
                        We believe that education is the foundation of peace, prosperity, and progress. 
                        By providing digital learning tools that work even in areas without internet, 
                        we're breaking down barriers and opening doors for students across our nation.
                    </p>
                    
                    <div class="mt-8 flex items-center gap-4">
                        <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center text-[#0F47AF]">
                            <i class="fas fa-eye"></i>
                        </div>
                        <div>
                            <h3 class="font-bold text-lg">Our Vision</h3>
                            <p class="text-gray-600">A South Sudan where every child can reach their full potential through education.</p>
                        </div>
                    </div>
                </div>
                
                <div class="relative" data-aos="fade-left">
                    <img src="https://images.unsplash.com/photo-1523050854058-8df90110c9f1?w=800&h=500&fit=crop" 
                         alt="Students learning together"
                         class="rounded-2xl shadow-2xl w-full h-auto">
                    <div class="absolute -bottom-6 -left-6 bg-white p-4 rounded-xl shadow-lg float">
                        <div class="flex items-center gap-3">
                            <div class="w-12 h-12 bg-[#078930] rounded-full flex items-center justify-center text-white">
                                <i class="fas fa-heart"></i>
                            </div>
                            <div>
                                <div class="font-bold"><?php echo number_format($studentsReached); ?>+</div>
                                <div class="text-sm text-gray-600">Lives impacted</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Our Story Timeline -->
    <section class="py-20 bg-gray-50">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12" data-aos="fade-up">
                <h2 class="text-3xl md:text-4xl font-bold mb-4">
                    Our <span class="gradient-text">Journey</span>
                </h2>
                <p class="text-xl text-gray-600 max-w-3xl mx-auto">
                    From a simple idea to a movement transforming education across South Sudan
                </p>
            </div>

            <div class="grid md:grid-cols-1 gap-6">
                <?php foreach ($milestones as $index => $milestone): ?>
                <div class="bg-white p-6 rounded-xl shadow-md milestone-card" data-aos="fade-up" data-aos-delay="<?php echo $index * 100; ?>">
                    <div class="inline-block px-4 py-2 gradient-bg text-white font-bold rounded-full mb-3">
                        <?php echo $milestone['year']; ?>
                    </div>
                    <h3 class="text-xl font-bold mb-3"><?php echo $milestone['title']; ?></h3>
                    <p class="text-gray-600"><?php echo $milestone['description']; ?></p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Core Values -->
    <section class="py-20 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12" data-aos="fade-up">
                <h2 class="text-3xl md:text-4xl font-bold mb-4">
                    Our <span class="gradient-text">Core Values</span>
                </h2>
                <p class="text-xl text-gray-600 max-w-3xl mx-auto">
                    The principles that guide everything we do
                </p>
            </div>

            <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-8">
                <?php foreach ($coreValues as $index => $value): ?>
                <div class="value-card bg-white p-8 rounded-xl border border-gray-200 hover:border-transparent shadow-sm"
                     data-aos="fade-up" data-aos-delay="<?php echo $index * 100; ?>">
                    <div class="w-16 h-16 gradient-bg rounded-xl flex items-center justify-center text-white text-2xl mb-6">
                        <i class="fas <?php echo $value['icon']; ?>"></i>
                    </div>
                    <h3 class="text-xl font-bold mb-3"><?php echo $value['title']; ?></h3>
                    <p class="text-gray-600"><?php echo $value['description']; ?></p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Our Programs -->
    <section class="py-20 bg-gradient-to-br from-blue-50 to-green-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12" data-aos="fade-up">
                <h2 class="text-3xl md:text-4xl font-bold mb-4">
                    Our <span class="gradient-text">Programs</span>
                </h2>
                <p class="text-xl text-gray-600 max-w-3xl mx-auto">
                    How we're making quality education accessible to every child
                </p>
            </div>

            <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-8">
                <?php foreach ($programs as $index => $program): ?>
                <div class="program-card bg-white p-6 rounded-xl border border-gray-200 shadow-sm"
                     data-aos="fade-up" data-aos-delay="<?php echo $index * 100; ?>">
                    <div class="flex items-center gap-4 mb-4">
                        <div class="w-14 h-14 rounded-xl flex items-center justify-center text-white text-2xl"
                             style="background-color: <?php echo $program['color']; ?>">
                            <i class="fas <?php echo $program['icon']; ?>"></i>
                        </div>
                        <h3 class="text-xl font-bold"><?php echo $program['title']; ?></h3>
                    </div>
                    <p class="text-gray-600"><?php echo $program['description']; ?></p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Partners -->
    <section class="py-20 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12" data-aos="fade-up">
                <h2 class="text-3xl md:text-4xl font-bold mb-4">
                    Our <span class="gradient-text">Partners</span>
                </h2>
                <p class="text-xl text-gray-600 max-w-3xl mx-auto">
                    Working together with organizations that share our vision
                </p>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-6 items-center">
                <?php foreach ($partners as $partner): ?>
                <div class="partner-logo text-center">
                    <div class="h-16 mx-auto bg-gray-100 rounded-lg flex items-center justify-center text-sm text-gray-600 font-medium px-3">
                        <?php echo $partner['name']; ?>
                    </div>
                    <p class="text-xs text-gray-400 mt-2"><?php echo $partner['type']; ?></p>
                </div>
                <?php endforeach; ?>
            </div>
            
            <div class="text-center mt-12">
                <a href="partner.php" class="inline-flex px-6 py-3 border-2 border-[#0F47AF] text-[#0F47AF] font-semibold rounded-full hover:bg-[#0F47AF] hover:text-white transition-all">
                    Become a Partner
                </a>
            </div>
        </div>
    </section>

    <!-- Testimonials -->
    <section class="py-20 bg-gray-50">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12" data-aos="fade-up">
                <h2 class="text-3xl md:text-4xl font-bold mb-4">
                    What People <span class="gradient-text">Say About Us</span>
                </h2>
                <p class="text-xl text-gray-600">Voices from our community</p>
            </div>

            <div class="grid md:grid-cols-3 gap-8">
                <div class="bg-white p-6 rounded-xl shadow-sm" data-aos="fade-up" data-aos-delay="100">
                    <i class="fas fa-quote-right text-4xl text-[#0F47AF] opacity-20 mb-4 block"></i>
                    <p class="text-gray-700 mb-4 italic">
                        "ZEST SSD has transformed how I teach. My students can access materials even when they're at home, and the video lessons help them understand difficult concepts."
                    </p>
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 bg-[#0F47AF] rounded-full flex items-center justify-center text-white font-bold">
                            JD
                        </div>
                        <div>
                            <h4 class="font-semibold">John Deng</h4>
                            <p class="text-xs text-gray-500">Teacher, Juba</p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-xl shadow-sm" data-aos="fade-up" data-aos-delay="200">
                    <i class="fas fa-quote-right text-4xl text-[#078930] opacity-20 mb-4 block"></i>
                    <p class="text-gray-700 mb-4 italic">
                        "Before ZEST, I had to share one textbook with five other students. Now I can study on my phone anytime. My grades have improved so much!"
                    </p>
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 bg-[#078930] rounded-full flex items-center justify-center text-white font-bold">
                            AM
                        </div>
                        <div>
                            <h4 class="font-semibold">Achol Malakal</h4>
                            <p class="text-xs text-gray-500">Student, Malakal</p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-xl shadow-sm" data-aos="fade-up" data-aos-delay="300">
                    <i class="fas fa-quote-right text-4xl text-[#DA121A] opacity-20 mb-4 block"></i>
                    <p class="text-gray-700 mb-4 italic">
                        "As a parent, I worry about my children's education. ZEST gives me peace of mind knowing they have access to quality learning materials."
                    </p>
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 bg-[#DA121A] rounded-full flex items-center justify-center text-white font-bold">
                            NN
                        </div>
                        <div>
                            <h4 class="font-semibold">Nyibol Nyandeng</h4>
                            <p class="text-xs text-gray-500">Parent, Wau</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Call to Action -->
    <section class="py-20 gradient-bg text-white">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
            <h2 class="text-3xl md:text-4xl font-bold mb-6" data-aos="fade-up">
                Join Us in <span class="text-[#FCDD09]">Transforming Education</span>
            </h2>
            <p class="text-xl text-blue-100 mb-8 max-w-2xl mx-auto" data-aos="fade-up" data-aos-delay="100">
                Whether you're a teacher, student, parent, or partner, there's a place for you in our community.
            </p>
            <div class="flex flex-wrap gap-4 justify-center" data-aos="fade-up" data-aos-delay="200">
                <a href="signup.php" class="px-8 py-4 bg-white text-[#0F47AF] font-semibold rounded-full hover:shadow-lg transition-all hover-scale">
                    Create Free Account
                </a>
                <a href="volunteer.php" class="px-8 py-4 border-2 border-white text-white font-semibold rounded-full hover:bg-white hover:text-[#0F47AF] transition-all">
                    Volunteer With Us
                </a>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="bg-gray-900 text-gray-300">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
            <div class="grid md:grid-cols-4 gap-8 mb-8">
                <!-- Company Info -->
                <div>
                    <div class="flex items-center gap-2 mb-4">
                        <div class="w-10 h-10 gradient-bg rounded-lg flex items-center justify-center">
                            <i class="fas fa-graduation-cap text-white"></i>
                        </div>
                        <span class="text-xl font-bold text-white">ZEST SSD</span>
                    </div>
                    <p class="text-sm mb-4">
                        Transforming education in South Sudan through technology, community, and shared ideas.
                    </p>
                    <div class="flex gap-4">
                        <a href="#" class="text-gray-400 hover:text-white transition-colors"><i class="fab fa-facebook-f"></i></a>
                        <a href="#" class="text-gray-400 hover:text-white transition-colors"><i class="fab fa-twitter"></i></a>
                        <a href="#" class="text-gray-400 hover:text-white transition-colors"><i class="fab fa-instagram"></i></a>
                        <a href="#" class="text-gray-400 hover:text-white transition-colors"><i class="fab fa-linkedin-in"></i></a>
                    </div>
                </div>

                <!-- Quick Links -->
                <div>
                    <h3 class="text-white font-semibold mb-4">Quick Links</h3>
                    <ul class="space-y-2 text-sm">
                        <li><a href="about.php" class="hover:text-white transition-colors">About Us</a></li>
                        <li><a href="team.php" class="hover:text-white transition-colors">Our Team</a></li>
                        <li><a href="impact.php" class="hover:text-white transition-colors">Our Impact</a></li>
                        <li><a href="contact.php" class="hover:text-white transition-colors">Contact</a></li>
                    </ul>
                </div>

                <!-- Resources -->
                <div>
                    <h3 class="text-white font-semibold mb-4">Resources</h3>
                    <ul class="space-y-2 text-sm">
                        <li><a href="index.php" class="hover:text-white transition-colors">Home</a></li>
                        <li><a href="primary8.php" class="hover:text-white transition-colors">Primary 8</a></li>
                        <li><a href="secondary.php" class="hover:text-white transition-colors">Secondary</a></li>
                        <li><a href="teachers.php" class="hover:text-white transition-colors">Our Teachers</a></li>
                    </ul>
                </div>

                <!-- Contact -->
                <div>
                    <h3 class="text-white font-semibold mb-4">Contact</h3>
                    <ul class="space-y-2 text-sm">
                        <li class="flex items-center gap-2"><i class="fas fa-envelope w-4"></i> support@zestssd.com</li>
                        <li class="flex items-center gap-2"><i class="fas fa-phone w-4"></i> +211 920 000 000</li>
                        <li class="flex items-center gap-2"><i class="fas fa-map-marker-alt w-4"></i> Juba, South Sudan</li>
                    </ul>
                </div>
            </div>

            <div class="border-t border-gray-800 pt-8 text-center text-sm">
                <p>&copy; <?php echo $currentYear; ?> ZEST SSD. All rights reserved. Built with <i class="fas fa-heart text-red-500"></i> for the future of South Sudan</p>
            </div>
        </div>
    </footer>

    <!-- Scripts -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        // Initialize AOS
        AOS.init({
            duration: 800,
            once: true,
            offset: 100
        });

        // Navbar scroll effect
        const navbar = document.getElementById('navbar');
        window.addEventListener('scroll', function() {
            if (window.scrollY > 100) {
                navbar.classList.add('shadow-md');
            } else {
                navbar.classList.remove('shadow-md');
            }
        });

        // Smooth scroll for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });
    </script>
</body>
</html>