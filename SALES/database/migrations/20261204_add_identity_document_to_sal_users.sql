USE itprofel_3b;

ALTER TABLE sal_users
    ADD COLUMN IF NOT EXISTS identity_document_path VARCHAR(255) DEFAULT NULL AFTER avatar_path;
