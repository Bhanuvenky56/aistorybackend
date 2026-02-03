-- Fix password column truncation issue
USE ai_story_generator_db;

-- Check current password column structure
SHOW COLUMNS FROM users LIKE 'password';

-- Fix password column to support full hash length
ALTER TABLE users MODIFY password VARCHAR(255) NOT NULL;

-- Check hash lengths of existing users
SELECT id, email, LENGTH(password) AS hash_length, 
       SUBSTRING(password, 1, 10) AS hash_start 
FROM users;

-- Add unique constraints to prevent duplicate emails/mobiles
ALTER TABLE users ADD UNIQUE KEY uniq_email (email);
ALTER TABLE users ADD UNIQUE KEY uniq_mobile (mobile_number);
