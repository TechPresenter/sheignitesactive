-- Two-step sign-in (authenticator app) for admin accounts.
ALTER TABLE admin_users
  ADD COLUMN totp_secret     VARCHAR(255) NULL AFTER password_hash,
  ADD COLUMN totp_enabled    TINYINT(1)   NOT NULL DEFAULT 0 AFTER totp_secret,
  ADD COLUMN totp_last_step  INT UNSIGNED NULL AFTER totp_enabled,
  ADD COLUMN totp_backup     TEXT         NULL AFTER totp_last_step,
  ADD COLUMN totp_enabled_at DATETIME     NULL AFTER totp_backup;
