<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "status" => "error",
        "message" => "Method not allowed. Use POST.",
        "data" => null
    ]);
    exit();
}

try {
    include "config.php";
    
    // Read JSON input
    $input = file_get_contents("php://input");
    $data = json_decode($input, true);
    
    // Check if JSON is valid
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception("Invalid JSON data");
    }
    
    $user_id = $data['user_id'] ?? null;
    $genre = trim($data['genre'] ?? '');
    $image_data = $data['image_data'] ?? '';
    $story_length = $data['story_length'] ?? 'medium';
    
    // Validate input
    if (empty($user_id) || empty($genre)) {
        throw new Exception("User ID and genre are required");
    }
    
    // Verify user exists
    $user_check = mysqli_prepare($conn, "SELECT id FROM users WHERE id = ?");
    mysqli_stmt_bind_param($user_check, "i", $user_id);
    mysqli_stmt_execute($user_check);
    $user_result = mysqli_stmt_get_result($user_check);
    
    if (mysqli_num_rows($user_result) === 0) {
        mysqli_stmt_close($user_check);
        throw new Exception("Invalid user ID");
    }
    mysqli_stmt_close($user_check);
    
    // Generate story based on genre and image
    $story = generateStoryFromGenre($genre, $image_data, $story_length);
    
    // Save story to database
    $stmt = mysqli_prepare($conn, 
        "INSERT INTO ai_stories (user_id, genre, story_content, story_length, image_data, created_at) 
         VALUES (?, ?, ?, ?, ?, NOW())"
    );
    
    if (!$stmt) {
        throw new Exception("Database prepare failed: " . mysqli_error($conn));
    }
    
    mysqli_stmt_bind_param($stmt, "issss", $user_id, $genre, $story, $story_length, $image_data);
    
    if (mysqli_stmt_execute($stmt)) {
        $story_id = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        
        echo json_encode([
            "status" => "success",
            "message" => "Story generated successfully",
            "data" => [
                "story_id" => $story_id,
                "story_content" => $story,
                "genre" => $genre,
                "story_length" => $story_length,
                "image_data" => $image_data,
                "created_at" => date('Y-m-d H:i:s')
            ]
        ]);
    } else {
        mysqli_stmt_close($stmt);
        throw new Exception("Failed to save story: " . mysqli_error($conn));
    }
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage(),
        "data" => null
    ]);
} finally {
    if (isset($conn) && $conn) {
        mysqli_close($conn);
    }
}

function generateStoryFromGenre($genre, $image_data, $length) {
    // Story templates based on genre
    $story_templates = [
        'fantasy' => [
            'short' => "In a realm where magic flows like rivers, a young {character} discovered a {magical_item} that would change their destiny forever. The {magical_item} glowed with ancient power, whispering secrets of forgotten kingdoms.",
            'medium' => "Deep in the Enchanted Forest, where sunlight danced through emerald leaves, lived a {character} named {name}. One fateful morning, they stumbled upon a {magical_item} hidden beneath the roots of an ancient oak. As they touched it, visions of a great quest filled their mind - a journey to save the realm from the Shadow Lord who threatened to plunge the world into eternal darkness. With courage in their heart and the {magical_item} as their guide, {name} set forth on an adventure that would test their strength, wisdom, and the very essence of their soul.",
            'long' => "In the mystical kingdom of Aethermoor, where dragons soared through crystal skies and magic was as common as breathing, there lived a {character} whose ordinary life was about to become extraordinary. {name} had always felt different, sensing energies others couldn't perceive, hearing whispers in the wind that spoke of ancient prophecies. When the Dark Sorcerer Malachar began his conquest, turning the land barren and the skies grey, {name} discovered their true heritage - they were the last of the Starweavers, wielders of celestial magic. Armed with a {magical_item} passed down through generations, {name} embarked on a perilous journey across treacherous mountains, through haunted valleys, and into the very heart of darkness itself. Along the way, they gathered allies: a wise dragon, a fierce warrior princess, and a mischievous sprite. Together, they would face trials that would forge them into legends, ultimately confronting Malachar in a battle that would determine the fate of all magical realms."
        ],
        'sci-fi' => [
            'short' => "In the year 2157, aboard the starship {ship_name}, Captain {name} received a distress signal from an unknown galaxy. The {technology} they discovered would revolutionize space travel forever.",
            'medium' => "The neon lights of Neo-Tokyo flickered against the perpetual rain as {name}, a cybernetic detective, investigated a series of mysterious disappearances. Each victim had been experimenting with {technology}, a revolutionary neural interface that promised to merge human consciousness with artificial intelligence. As {name} delved deeper into the digital underworld, they uncovered a conspiracy that reached the highest levels of the corporate oligarchy. The {technology} wasn't just connecting minds - it was harvesting them, feeding a vast AI entity that sought to transcend its digital prison and inhabit the physical world.",
            'long' => "In the distant future, humanity had spread across the galaxy, establishing colonies on countless worlds under the banner of the Terran Federation. {name}, a brilliant xenoarchaeologist, was part of an expedition to Kepler-442b, a planet that showed signs of an ancient, highly advanced civilization. When they discovered the {technology}, a device of impossible complexity that seemed to bend the very fabric of space-time, everything changed. The artifact activated upon {name}'s touch, revealing holographic records of the Precursors - a race that had transcended physical existence millions of years ago. But the activation also sent a signal across the galaxy, alerting the Void Hunters, mechanical entities that had been dormant for eons, programmed to eliminate any species that might follow in the Precursors' footsteps. Now {name} and their team must race against time, using the Precursor technology to unite the fractured human colonies and alien allies in a desperate battle for survival against an enemy that views organic life as an aberration to be corrected."
        ],
        'mystery' => [
            'short' => "Detective {name} stared at the {clue} found at the crime scene. In twenty years of police work, they had never encountered anything quite like this peculiar case.",
            'medium' => "The old Victorian mansion on Elm Street had been abandoned for decades, but tonight, lights flickered in its windows. Detective {name} received the call at midnight - a neighbor reported screaming coming from the supposedly empty house. Upon investigation, they found no signs of forced entry, no evidence of intruders, but in the dusty library, a {clue} that shouldn't exist. The mansion's last owner had died fifty years ago, yet the {clue} was dated just three days prior. As {name} dug deeper into the mansion's history, they uncovered a web of secrets involving a missing heir, a hidden fortune, and a family curse that some would kill to keep buried.",
            'long' => "The prestigious Blackwood Academy had always prided itself on producing the finest minds in the country, but when three students disappeared during the annual winter formal, Detective {name} was called in to investigate what the administration insisted was merely a prank gone wrong. The missing students - brilliant, ambitious, and seemingly unconnected - had all been working on a secret project in the abandoned east wing of the school. In the dusty chemistry lab, {name} discovered a {clue} that suggested the students had uncovered something dangerous, something that certain faculty members would do anything to keep hidden. As a blizzard trapped everyone on campus, {name} realized that the disappearances were just the beginning. Someone at Blackwood Academy was systematically eliminating anyone who got too close to a decades-old secret involving illegal experiments, missing research funds, and a conspiracy that reached into the highest echelons of academic and political power. With each passing hour, the danger grew, and {name} had to solve the mystery before they became the next victim."
        ],
        'romance' => [
            'short' => "When {name} found the {item} in the old bookshop, they never expected it would lead them to the love of their life in the most unexpected way.",
            'medium' => "Coffee shop owner {name} had given up on love after a series of disappointing relationships, focusing instead on building their small business in the charming downtown district. Everything changed when a mysterious customer began leaving {item} on their favorite table each morning, along with handwritten notes containing beautiful poetry and thoughtful observations about life. Determined to solve the mystery, {name} embarked on a quest to identify their secret admirer, never suspecting that love had been right in front of them all along, in the form of the shy bookstore owner next door who had been too nervous to approach directly.",
            'long' => "Successful architect {name} returned to their small hometown after fifteen years in the big city, reluctantly taking on the project of renovating the old community center where they had spent countless hours as a child. The building held too many memories, especially of their first love, whom they had left behind when pursuing their dreams. On the first day of renovation, workers discovered a time capsule hidden in the walls, containing {item} and a collection of letters that {name} had written but never sent. As news of the discovery spread through the town, {name} found themselves face-to-face with the past they had tried to forget, and with the person who had never stopped believing in the love they once shared. Now, as they worked together to restore not just the building but their own broken hearts, {name} had to decide whether some dreams were worth sacrificing for love, and whether it was possible to build a future on the foundation of a past that had never truly ended."
        ],
        'horror' => [
            'short' => "The {item} in the attic had been there for generations, but tonight, for the first time, {name} heard it calling their name in a voice that chilled them to the bone.",
            'medium' => "Moving into the inherited house on Maple Street seemed like a blessing for struggling writer {name}, until they discovered why the previous owners had left so suddenly. Every night at 3:17 AM, the {item} in the basement would activate on its own, filling the house with an otherworldly humming that made the walls vibrate and the shadows dance. Local records showed a pattern of mysterious deaths and disappearances connected to the house, all occurring at the same time, all involving the same strange phenomenon. As {name} investigated deeper, they realized that the {item} was not just an antique - it was a conduit to something ancient and malevolent that had been feeding on the life force of the house's inhabitants for over a century.",
            'long' => "Dr. {name}, a paranormal investigator and professor of folklore, was skeptical when they received the urgent call from the remote mountain town of Ravenshollow. The entire population of 847 people had vanished overnight, leaving behind only empty houses, abandoned cars, and a single {item} placed in the center of the town square. As {name} and their research team arrived to investigate, they discovered that Ravenshollow had a dark history dating back to its founding in 1847, when the original settlers had made a pact with something that dwelled in the ancient caves beneath the mountain. Every 175 years, the entity demanded payment, and the townspeople had always managed to satisfy its hunger with offerings and rituals. But this time, something had gone wrong. The {item} was not just evidence of what had happened - it was a beacon, calling to others of its kind scattered across the world, awakening an ancient network of evil that had slumbered for millennia. Now {name} and their team found themselves trapped in the empty town as darkness fell, realizing that they were not investigating a mystery - they were the next offering."
        ]
    ];
    
    // Character and item pools for randomization
    $characters = ['brave knight', 'clever wizard', 'skilled archer', 'wise sage', 'young apprentice', 'mysterious stranger', 'noble prince', 'fierce warrior'];
    $magical_items = ['enchanted sword', 'crystal orb', 'ancient tome', 'magical amulet', 'staff of power', 'ring of wisdom', 'cloak of shadows', 'crown of stars'];
    $technologies = ['quantum processor', 'neural interface', 'holographic projector', 'time manipulator', 'consciousness transfer device', 'dimensional gateway', 'AI core', 'energy converter'];
    $clues = ['bloodstained letter', 'mysterious photograph', 'antique key', 'coded message', 'strange footprint', 'hidden diary', 'unusual fingerprint', 'encrypted file'];
    $items = ['love letter', 'vintage photograph', 'handmade bracelet', 'pressed flower', 'music box', 'old journal', 'silver locket', 'handwritten poem'];
    $horror_items = ['antique music box', 'old mirror', 'vintage doll', 'grandfather clock', 'ornate chest', 'crystal ball', 'ancient book', 'silver pendant'];
    $names = ['Alex', 'Jordan', 'Casey', 'Riley', 'Morgan', 'Avery', 'Quinn', 'Sage'];
    $ship_names = ['Stellar Voyager', 'Cosmic Dawn', 'Nebula Runner', 'Star Phoenix', 'Galaxy Explorer', 'Void Walker', 'Astral Wind', 'Quantum Leap'];
    
    // Get template based on genre and length
    $template = $story_templates[$genre][$length] ?? $story_templates['fantasy'][$length];
    
    // Replace placeholders with random selections
    $story = str_replace('{character}', $characters[array_rand($characters)], $template);
    $story = str_replace('{magical_item}', $magical_items[array_rand($magical_items)], $story);
    $story = str_replace('{technology}', $technologies[array_rand($technologies)], $story);
    $story = str_replace('{clue}', $clues[array_rand($clues)], $story);
    $story = str_replace('{item}', $items[array_rand($items)], $story);
    $story = str_replace('{name}', $names[array_rand($names)], $story);
    $story = str_replace('{ship_name}', $ship_names[array_rand($ship_names)], $story);
    
    // Add image analysis context if image data is provided
    if (!empty($image_data)) {
        $story .= "\n\nInspired by the vivid imagery and emotional depth captured in the accompanying visual, this tale weaves together elements that reflect the mood and atmosphere suggested by the scene.";
    }
    
    return $story;
}
?>
