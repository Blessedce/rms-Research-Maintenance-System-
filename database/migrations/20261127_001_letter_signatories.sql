-- Who signs Ethical Approval letters, and from when. Each letter uses the
-- signatory whose effective_from is the latest date on or before the
-- application's approval date, so reprinting an old approval keeps the
-- Director who was in office at the time. New Directors are added by an
-- admin under Admin -> Letter signatories (no code change or deploy).
CREATE TABLE IF NOT EXISTS letter_signatories (
  id int NOT NULL AUTO_INCREMENT,
  name varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  title varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  closing varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Regards,',
  signature_path varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  effective_from date NOT NULL,
  created_by int DEFAULT NULL,
  created_at timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_effective_from (effective_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The Director on the original template signs every letter until a successor
-- is added.
INSERT INTO letter_signatories (name, title, closing, signature_path, effective_from)
SELECT 'Prof. Dewin Sikalumbi', 'Director - Research and Innovation', 'Regards,',
       'assets/letter/director-signature.jpeg', '2000-01-01'
  FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM letter_signatories);
