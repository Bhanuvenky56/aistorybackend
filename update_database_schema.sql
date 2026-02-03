-- Additional tables for complete AI Story Generator functionality
-- Run this after setup_ai_story_database.sql

-- Disable foreign key checks temporarily
SET FOREIGN_KEY_CHECKS = 0;

-- User notifications table
CREATE TABLE IF NOT EXISTS user_notifications (
    notification_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('info', 'success', 'warning', 'error', 'story_generated', 'template_added') DEFAULT 'info',
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_notifications (user_id, is_read),
    INDEX idx_notification_created (created_at)
);

-- Story sharing table
CREATE TABLE IF NOT EXISTS story_shares (
    share_id INT AUTO_INCREMENT PRIMARY KEY,
    story_id INT NOT NULL,
    user_id INT NOT NULL,
    share_type ENUM('public', 'private', 'link') DEFAULT 'public',
    share_url VARCHAR(255) UNIQUE,
    view_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NULL,
    FOREIGN KEY (story_id) REFERENCES ai_stories(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_story_shares (story_id, share_type),
    INDEX idx_share_url (share_url)
);

-- Search history table
CREATE TABLE IF NOT EXISTS search_history (
    search_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    search_query VARCHAR(500) NOT NULL,
    search_type ENUM('stories', 'templates', 'users', 'all') DEFAULT 'all',
    results_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_search (user_id, created_at),
    INDEX idx_search_query (search_query)
);

-- User sessions table for better authentication
CREATE TABLE IF NOT EXISTS user_sessions (
    session_id VARCHAR(255) PRIMARY KEY,
    user_id INT NOT NULL,
    device_info TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_sessions (user_id, is_active),
    INDEX idx_session_expires (expires_at)
);

-- Password reset tokens table
CREATE TABLE IF NOT EXISTS password_reset_tokens (
    token_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token VARCHAR(255) UNIQUE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NOT NULL,
    is_used BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_reset_token (token),
    INDEX idx_token_expires (expires_at)
);

-- Story comments table (for future social features)
CREATE TABLE IF NOT EXISTS story_comments (
    comment_id INT AUTO_INCREMENT PRIMARY KEY,
    story_id INT NOT NULL,
    user_id INT NOT NULL,
    comment_text TEXT NOT NULL,
    parent_comment_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    is_deleted BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (story_id) REFERENCES ai_stories(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (parent_comment_id) REFERENCES story_comments(comment_id) ON DELETE CASCADE,
    INDEX idx_story_comments (story_id, created_at),
    INDEX idx_user_comments (user_id, created_at)
);

-- Story ratings table
CREATE TABLE IF NOT EXISTS story_ratings (
    rating_id INT AUTO_INCREMENT PRIMARY KEY,
    story_id INT NOT NULL,
    user_id INT NOT NULL,
    rating INT CHECK (rating >= 1 AND rating <= 5),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (story_id) REFERENCES ai_stories(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_story_rating (story_id, user_id),
    INDEX idx_story_ratings (story_id, rating)
);

-- User achievements table (gamification)
CREATE TABLE IF NOT EXISTS user_achievements (
    achievement_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    achievement_type VARCHAR(100) NOT NULL,
    achievement_name VARCHAR(255) NOT NULL,
    description TEXT,
    earned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_achievements (user_id, earned_at),
    INDEX idx_achievement_type (achievement_type)
);

-- Insert sample notifications
INSERT INTO user_notifications (user_id, title, message, type) VALUES
(1, 'Welcome to AI Story Generator!', 'Start creating amazing stories with AI assistance.', 'info'),
(1, 'Story Generated Successfully', 'Your fantasy adventure story "The Enchanted Quest" is ready!', 'story_generated'),
(1, 'New Template Available', 'Check out the new Horror template collection.', 'template_added');

-- Insert sample achievements
INSERT INTO user_achievements (user_id, achievement_type, achievement_name, description) VALUES
(1, 'first_story', 'First Story Creator', 'Created your first AI-generated story'),
(1, 'genre_explorer', 'Genre Explorer', 'Tried stories from 3 different genres'),
(1, 'daily_creator', 'Daily Creator', 'Created a story every day for a week');

-- Update existing tables with additional columns if needed
ALTER TABLE ai_stories 
ADD COLUMN IF NOT EXISTS view_count INT DEFAULT 0,
ADD COLUMN IF NOT EXISTS share_count INT DEFAULT 0,
ADD COLUMN IF NOT EXISTS average_rating DECIMAL(3,2) DEFAULT 0.00,
ADD COLUMN IF NOT EXISTS rating_count INT DEFAULT 0;

ALTER TABLE story_templates 
ADD COLUMN IF NOT EXISTS usage_count INT DEFAULT 0,
ADD COLUMN IF NOT EXISTS average_rating DECIMAL(3,2) DEFAULT 0.00,
ADD COLUMN IF NOT EXISTS is_premium BOOLEAN DEFAULT FALSE;

-- Create indexes for better performance
CREATE INDEX IF NOT EXISTS idx_stories_genre_created ON ai_stories(genre, created_at);
CREATE INDEX IF NOT EXISTS idx_stories_user_created ON ai_stories(user_id, created_at);
CREATE INDEX IF NOT EXISTS idx_favorites_user ON user_favorites(user_id);
CREATE INDEX IF NOT EXISTS idx_settings_user ON user_settings(user_id);

-- Create views for common queries
CREATE OR REPLACE VIEW popular_stories AS
SELECT 
    s.*,
    u.full_name as author_name,
    COALESCE(s.view_count, 0) + COALESCE(s.share_count, 0) * 2 + COALESCE(s.rating_count, 0) * 3 as popularity_score
FROM ai_stories s
JOIN users u ON s.user_id = u.id
WHERE s.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
ORDER BY popularity_score DESC;

CREATE OR REPLACE VIEW user_story_stats AS
SELECT 
    u.id as user_id,
    u.full_name as name,
    COUNT(s.id) as total_stories,
    COUNT(CASE WHEN s.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as stories_this_week,
    COUNT(CASE WHEN s.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as stories_this_month,
    AVG(s.average_rating) as avg_story_rating,
    SUM(s.view_count) as total_views
FROM users u
LEFT JOIN ai_stories s ON u.id = s.user_id
GROUP BY u.id, u.full_name;

-- Create stored procedures for common operations
DELIMITER //

CREATE OR REPLACE PROCEDURE GetUserDashboardData(IN p_user_id INT)
BEGIN
    -- Get user stats
    SELECT * FROM user_story_stats WHERE user_id = p_user_id;
    
    -- Get recent stories
    SELECT * FROM ai_stories WHERE user_id = p_user_id ORDER BY created_at DESC LIMIT 5;
    
    -- Get recent notifications
    SELECT * FROM user_notifications WHERE user_id = p_user_id AND is_read = FALSE ORDER BY created_at DESC LIMIT 5;
    
    -- Get achievements
    SELECT * FROM user_achievements WHERE user_id = p_user_id ORDER BY earned_at DESC LIMIT 10;
END //

CREATE OR REPLACE PROCEDURE UpdateStoryStats(IN p_story_id INT, IN p_action VARCHAR(20))
BEGIN
    CASE p_action
        WHEN 'view' THEN
            UPDATE ai_stories SET view_count = view_count + 1 WHERE id = p_story_id;
        WHEN 'share' THEN
            UPDATE ai_stories SET share_count = share_count + 1 WHERE id = p_story_id;
        WHEN 'rate' THEN
            UPDATE ai_stories SET 
                average_rating = (SELECT AVG(rating) FROM story_ratings WHERE story_id = p_story_id),
                rating_count = (SELECT COUNT(*) FROM story_ratings WHERE story_id = p_story_id)
            WHERE id = p_story_id;
    END CASE;
END //

DELIMITER ;

-- Insert additional sample data for testing
INSERT INTO story_shares (story_id, user_id, share_type, share_url) VALUES
(1, 1, 'public', 'https://aistorygen.com/share/abc123'),
(2, 1, 'link', 'https://aistorygen.com/share/def456');

INSERT INTO search_history (user_id, search_query, search_type, results_count) VALUES
(1, 'fantasy adventure', 'stories', 5),
(1, 'sci-fi template', 'templates', 3),
(1, 'mystery', 'all', 8);

-- Update story view counts for sample data
UPDATE ai_stories SET view_count = FLOOR(RAND() * 100) + 10 WHERE id <= 5;
UPDATE ai_stories SET share_count = FLOOR(RAND() * 20) + 1 WHERE id <= 5;

-- Re-enable foreign key checks
SET FOREIGN_KEY_CHECKS = 1;
