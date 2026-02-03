-- Enhanced Database setup for AI Story Generator
CREATE DATABASE IF NOT EXISTS ai_story_generator_db;
USE ai_story_generator_db;

-- Disable foreign key checks temporarily
SET FOREIGN_KEY_CHECKS = 0;

-- Users table with enhanced fields for AI Story Generator
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(255) NOT NULL,
    mobile_number VARCHAR(20) UNIQUE NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    flat_number VARCHAR(50),
    password VARCHAR(255) NOT NULL,
    avatar_url VARCHAR(500),
    bio TEXT,
    join_date DATE DEFAULT (CURRENT_DATE),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- AI Stories table with enhanced features
CREATE TABLE IF NOT EXISTS ai_stories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    genre VARCHAR(50) NOT NULL,
    story_content TEXT NOT NULL,
    story_length ENUM('short', 'medium', 'long') DEFAULT 'medium',
    writing_style VARCHAR(50) DEFAULT 'descriptive',
    tone VARCHAR(50) DEFAULT 'neutral',
    character_names JSON,
    image_url VARCHAR(500),
    image_data LONGTEXT,
    word_count INT DEFAULT 0,
    is_favorite BOOLEAN DEFAULT FALSE,
    is_public BOOLEAN DEFAULT FALSE,
    tags JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_stories (user_id),
    INDEX idx_genre (genre),
    INDEX idx_favorites (user_id, is_favorite),
    INDEX idx_created_at (created_at)
);

-- Story Templates table
CREATE TABLE IF NOT EXISTS story_templates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    genre VARCHAR(50) NOT NULL,
    description TEXT,
    template_content TEXT NOT NULL,
    emoji VARCHAR(10),
    is_premium BOOLEAN DEFAULT FALSE,
    usage_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- User Favorites table for stories
CREATE TABLE IF NOT EXISTS user_favorites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    story_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (story_id) REFERENCES ai_stories(id) ON DELETE CASCADE,
    UNIQUE KEY unique_favorite (user_id, story_id)
);

-- User Settings table
CREATE TABLE IF NOT EXISTS user_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    theme_preference ENUM('light', 'dark', 'system') DEFAULT 'system',
    language_preference VARCHAR(10) DEFAULT 'en',
    font_size ENUM('small', 'medium', 'large') DEFAULT 'medium',
    notifications_enabled BOOLEAN DEFAULT TRUE,
    email_notifications BOOLEAN DEFAULT TRUE,
    push_notifications BOOLEAN DEFAULT TRUE,
    sound_enabled BOOLEAN DEFAULT TRUE,
    vibration_enabled BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_settings (user_id)
);

-- Notification Preferences table
CREATE TABLE IF NOT EXISTS notification_preferences (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    story_generation BOOLEAN DEFAULT TRUE,
    new_features BOOLEAN DEFAULT TRUE,
    community_updates BOOLEAN DEFAULT FALSE,
    quiet_hours_enabled BOOLEAN DEFAULT FALSE,
    quiet_hours_start TIME DEFAULT '22:00:00',
    quiet_hours_end TIME DEFAULT '07:00:00',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_notifications (user_id)
);

-- Story Analytics table
CREATE TABLE IF NOT EXISTS story_analytics (
    id INT AUTO_INCREMENT PRIMARY KEY,
    story_id INT NOT NULL,
    user_id INT NOT NULL,
    view_count INT DEFAULT 0,
    share_count INT DEFAULT 0,
    like_count INT DEFAULT 0,
    reading_time_seconds INT DEFAULT 0,
    last_viewed TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (story_id) REFERENCES ai_stories(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_story_analytics (story_id, user_id)
);

-- User Activity Log table
CREATE TABLE IF NOT EXISTS user_activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    activity_type ENUM('login', 'logout', 'story_created', 'story_shared', 'profile_updated') NOT NULL,
    activity_data JSON,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_activity (user_id, created_at),
    INDEX idx_activity_type (activity_type)
);

-- Insert enhanced sample data
INSERT INTO users (full_name, mobile_number, email, flat_number, password, bio) VALUES
('John Doe', '1234567890', 'john.doe@example.com', 'A101', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Creative storyteller passionate about AI-generated narratives'),
('Jane Smith', '0987654321', 'jane.smith@example.com', 'B205', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Fantasy enthusiast and digital artist');

-- Insert story templates
INSERT INTO story_templates (name, genre, description, template_content, emoji) VALUES
('Epic Fantasy Quest', 'Fantasy', 'A hero\'s journey through magical realms', 'In a realm where {setting}, a {hero_type} named {character_name} discovered {magical_item}...', '🧙‍♂️'),
('Space Adventure', 'Sci-Fi', 'Explore distant galaxies and alien civilizations', 'In the year {year}, aboard the {spaceship_name}, Captain {character_name} received {signal_type}...', '🚀'),
('Detective Mystery', 'Mystery', 'Solve puzzling crimes with clever deduction', 'Detective {character_name} arrived at the {crime_scene} where {mystery_element}...', '🔍'),
('Love Story', 'Romance', 'Heartwarming tales of love and relationships', '{character_name} never expected to find love in {setting}, but when they met {love_interest}...', '💕'),
('Haunted Tale', 'Horror', 'Spine-chilling supernatural stories', 'The old {location} had been abandoned for {time_period}, but {character_name} heard {supernatural_element}...', '👻'),
('Kids Adventure', 'Children', 'Fun and safe adventures for young readers', '{child_character} and their {companion} discovered a {magical_place} where {adventure_begins}...', '🧸');

-- Insert sample AI stories with enhanced data
INSERT INTO ai_stories (user_id, title, genre, story_content, story_length, writing_style, tone, character_names, word_count, is_favorite) VALUES
(1, 'The Enchanted Forest', 'Fantasy', 'In a realm where magic flows like rivers and ancient trees whisper secrets of forgotten times, a young wizard named Elara discovered a hidden path that would change her destiny forever. The forest seemed to pulse with an otherworldly energy, and every step she took revealed new wonders and dangers alike.', 'medium', 'descriptive', 'mysterious', '["Elara"]', 156, TRUE),
(1, 'Space Station Alpha', 'Sci-Fi', 'Captain Sarah Martinez received a mysterious signal from the edge of the galaxy while commanding Space Station Alpha. The signal contained coordinates to an unknown planet that appeared to be inhabited by an advanced civilization. As she prepared her crew for the journey, strange phenomena began occurring aboard the station.', 'long', 'cinematic', 'suspenseful', '["Sarah Martinez"]', 198, FALSE),
(2, 'The Missing Painting', 'Mystery', 'Detective Morgan investigated the theft of a priceless artwork from the city\'s most secure museum. The painting had vanished without a trace, leaving behind only a single red rose and a cryptic note. As Morgan delved deeper into the case, they uncovered a web of secrets that stretched back decades.', 'short', 'simple', 'intriguing', '["Morgan"]', 142, TRUE);

-- Insert user settings
INSERT INTO user_settings (user_id, theme_preference, language_preference, notifications_enabled) VALUES
(1, 'dark', 'en', TRUE),
(2, 'light', 'en', TRUE);

-- Insert notification preferences
INSERT INTO notification_preferences (user_id, story_generation, new_features, community_updates) VALUES
(1, TRUE, TRUE, FALSE),
(2, TRUE, TRUE, TRUE);

-- Insert user favorites
INSERT INTO user_favorites (user_id, story_id) VALUES
(1, 1),
(1, 3),
(2, 3);

-- Re-enable foreign key checks
SET FOREIGN_KEY_CHECKS = 1;
