-- Admin panel upgrade: additive schema changes for existing e_learning data.

ALTER TABLE users
    ADD COLUMN created_at TIMESTAMP NULL DEFAULT NULL AFTER email_verified,
    ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER created_at;

UPDATE users
SET created_at = CURRENT_TIMESTAMP
WHERE created_at IS NULL;

ALTER TABLE users
    MODIFY created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;

ALTER TABLE courses
    ADD COLUMN is_published TINYINT(1) NOT NULL DEFAULT 1 AFTER thumbnail,
    ADD COLUMN difficulty ENUM('Beginner', 'Intermediate', 'Advanced') NOT NULL DEFAULT 'Beginner' AFTER is_published,
    ADD COLUMN created_at TIMESTAMP NULL DEFAULT NULL AFTER difficulty;

UPDATE courses
SET created_at = CURRENT_TIMESTAMP
WHERE created_at IS NULL;

ALTER TABLE courses
    MODIFY created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;

CREATE TABLE IF NOT EXISTS course_quizzes (
    id INT NOT NULL AUTO_INCREMENT,
    course_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    passing_marks INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY course_quizzes_course_unique (course_id),
    CONSTRAINT course_quizzes_course_fk
        FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO course_quizzes (course_id, title, passing_marks, is_active)
SELECT id, title, 0, 1
FROM courses;

ALTER TABLE quiz_questions
    ADD COLUMN quiz_id INT NULL AFTER course_id,
    ADD COLUMN marks INT NOT NULL DEFAULT 1 AFTER position;

UPDATE quiz_questions q
JOIN course_quizzes cq ON cq.course_id = q.course_id
SET q.quiz_id = cq.id;

ALTER TABLE quiz_questions
    ADD CONSTRAINT quiz_questions_quiz_fk
        FOREIGN KEY (quiz_id) REFERENCES course_quizzes(id) ON DELETE CASCADE;

ALTER TABLE quiz_attempts
    ADD COLUMN quiz_id INT NULL AFTER course_id,
    ADD COLUMN passed TINYINT(1) NOT NULL DEFAULT 0 AFTER total_questions;

UPDATE quiz_attempts qa
JOIN course_quizzes cq ON cq.course_id = qa.course_id
SET qa.quiz_id = cq.id,
    qa.passed = 1;

ALTER TABLE quiz_attempts
    ADD CONSTRAINT quiz_attempts_quiz_fk
        FOREIGN KEY (quiz_id) REFERENCES course_quizzes(id) ON DELETE CASCADE;

ALTER TABLE quiz_attempt_answers
    ADD COLUMN marks_awarded INT NOT NULL DEFAULT 0 AFTER is_correct;

UPDATE quiz_attempt_answers aa
JOIN quiz_questions q ON q.id = aa.question_id
SET aa.marks_awarded = CASE WHEN aa.is_correct = 1 THEN q.marks ELSE 0 END;

CREATE TABLE IF NOT EXISTS learning_resources (
    id INT NOT NULL AUTO_INCREMENT,
    course_id INT NOT NULL,
    lesson_id INT NULL,
    title VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) NOT NULL DEFAULT 'application/pdf',
    file_size INT NOT NULL DEFAULT 0,
    uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY learning_resources_course_idx (course_id),
    KEY learning_resources_lesson_idx (lesson_id),
    CONSTRAINT learning_resources_course_fk
        FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    CONSTRAINT learning_resources_lesson_fk
        FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO learning_resources
    (course_id, lesson_id, title, original_name, file_path, mime_type, file_size)
SELECT course_id, id, CONCAT(title, ' notes'), file_path, file_path, 'application/pdf', 0
FROM lessons
WHERE file_path IS NOT NULL AND file_path <> '';

CREATE TABLE IF NOT EXISTS course_feedback (
    id INT NOT NULL AUTO_INCREMENT,
    course_id INT NOT NULL,
    user_id INT NOT NULL,
    rating TINYINT NOT NULL,
    feedback TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY course_feedback_user_course_unique (user_id, course_id),
    KEY course_feedback_course_idx (course_id),
    CONSTRAINT course_feedback_course_fk
        FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    CONSTRAINT course_feedback_user_fk
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
