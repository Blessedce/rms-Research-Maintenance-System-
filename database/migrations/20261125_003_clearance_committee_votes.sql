-- Ethics Committee voting: each member records one vote per application per
-- round (approve / revisions / reject, with comments and, for approvals, a
-- validity period). The application is decided automatically when one
-- outcome reaches the number of votes its review type needs
-- (Expedited 1, Normal 2, Full board 3). Votes are kept as an audit trail.
CREATE TABLE IF NOT EXISTS clearance_committee_votes (
  id int NOT NULL AUTO_INCREMENT,
  clearance_id int NOT NULL,
  reviewer_id int NOT NULL,
  round int NOT NULL DEFAULT 1,
  decision enum('approved','revision_required','rejected') COLLATE utf8mb4_unicode_ci NOT NULL,
  comments text COLLATE utf8mb4_unicode_ci,
  expiry_years tinyint DEFAULT NULL,
  created_at timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_vote (clearance_id, reviewer_id, round),
  KEY idx_reviewer (reviewer_id),
  CONSTRAINT committee_votes_clearance_fk FOREIGN KEY (clearance_id) REFERENCES ethical_clearances (id) ON DELETE CASCADE,
  CONSTRAINT committee_votes_reviewer_fk FOREIGN KEY (reviewer_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
