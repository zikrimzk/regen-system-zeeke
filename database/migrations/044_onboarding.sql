-- Welcome onboarding: admin-managed questions, each account's progress and answers.
-- Additive: nothing is dropped. Settings live in operations_settings under 'onboarding'; with no row the flow is
-- on for every account that has not finished it, and the free package claim is required while one is available.
CREATE TABLE IF NOT EXISTS onboarding_questions (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  question_key  VARCHAR(40)  NOT NULL UNIQUE,
  kind          VARCHAR(10)  NOT NULL DEFAULT 'choice',
  title_en      VARCHAR(200) NOT NULL,
  title_ms      VARCHAR(200) NOT NULL,
  options       JSON         NOT NULL,
  sort_order    INT          NOT NULL DEFAULT 0,
  active        TINYINT(1)   NOT NULL DEFAULT 1,
  version       INT          NOT NULL DEFAULT 1,
  updated_by    INT          NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_onboarding_question_admin FOREIGN KEY (updated_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_onboarding (
  user_id                 INT         NOT NULL PRIMARY KEY,
  started_at              DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  answered_at             DATETIME    NULL,
  offered_at              DATETIME    NULL,
  offered_package_id      INT         NULL,
  completed_at            DATETIME    NULL,
  outcome                 VARCHAR(12) NULL,
  suggestion_dismissed_at DATETIME    NULL,
  INDEX idx_user_onboarding_started (started_at),
  CONSTRAINT fk_user_onboarding_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_onboarding_answers (
  user_id      INT          NOT NULL,
  question_id  INT          NOT NULL,
  option_key   VARCHAR(40)  NOT NULL,
  option_label VARCHAR(200) NOT NULL,
  detail       VARCHAR(160) NOT NULL DEFAULT '',
  answered_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, question_id),
  INDEX idx_onboarding_answer_option (question_id, option_key),
  CONSTRAINT fk_onboarding_answer_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_onboarding_answer_question FOREIGN KEY (question_id) REFERENCES onboarding_questions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO onboarding_questions (question_key, kind, title_en, title_ms, sort_order, options) VALUES
('source', 'choice', 'Where did you first hear about Kerjayaku?', 'Di manakah anda mula-mula mendengar tentang Kerjayaku?', 10, JSON_ARRAY(
  JSON_OBJECT('key','instagram','en','Instagram','ms','Instagram','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','threads','en','Threads','ms','Threads','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','facebook','en','Facebook','ms','Facebook','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','linkedin','en','LinkedIn','ms','LinkedIn','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','tiktok','en','TikTok','ms','TikTok','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','whatsapp','en','WhatsApp','ms','WhatsApp','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','referral','en','A friend, family member, or colleague','ms','Rakan, ahli keluarga atau rakan sekerja','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','education','en','A school, college, university, or training centre','ms','Sekolah, kolej, universiti atau pusat latihan','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','career_fair','en','A career fair or programme','ms','Pameran atau program kerjaya','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','google','en','Google Search','ms','Carian Google','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','other','en','Other','ms','Lain-lain','active',TRUE,'detail',TRUE,'destination',NULL),
  JSON_OBJECT('key','unknown','en','I don’t remember','ms','Saya tidak ingat','active',TRUE,'detail',FALSE,'destination',NULL)
)),
('career_stage', 'choice', 'Which best describes your career stage right now?', 'Yang manakah paling menggambarkan peringkat kerjaya anda sekarang?', 20, JSON_ARRAY(
  JSON_OBJECT('key','studying','en','I’m studying or completing training','ms','Saya sedang belajar atau mengikuti latihan','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','finished','en','I recently finished studying or training','ms','Saya baru tamat belajar atau latihan','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','employed','en','I’m currently employed or self-employed','ms','Saya sedang bekerja atau bekerja sendiri','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','between_jobs','en','I’m between jobs and looking for work','ms','Saya sedang mencari pekerjaan baharu','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','returning','en','I’m preparing to return to work after a break','ms','Saya bersedia untuk kembali bekerja selepas berehat','active',TRUE,'detail',FALSE,'destination',NULL),
  JSON_OBJECT('key','other','en','Other','ms','Lain-lain','active',TRUE,'detail',TRUE,'destination',NULL)
)),
('first_goal', 'goal', 'What would you like to do first in Kerjayaku?', 'Apakah yang anda mahu lakukan dahulu di Kerjayaku?', 30, JSON_ARRAY(
  JSON_OBJECT('key','first_resume','en','Build my first resume','ms','Bina resume pertama saya','active',TRUE,'detail',FALSE,'destination','resume'),
  JSON_OBJECT('key','update_resume','en','Update my resume','ms','Kemas kini resume saya','active',TRUE,'detail',FALSE,'destination','resume'),
  JSON_OBJECT('key','cover_letter','en','Write a cover letter','ms','Tulis surat lamaran','active',TRUE,'detail',FALSE,'destination','cover_letter'),
  JSON_OBJECT('key','templates','en','Browse resume templates','ms','Lihat templat resume','active',TRUE,'detail',FALSE,'destination','templates'),
  JSON_OBJECT('key','explore','en','Explore Kerjayaku first','ms','Terokai Kerjayaku dahulu','active',TRUE,'detail',FALSE,'destination','overview')
));
