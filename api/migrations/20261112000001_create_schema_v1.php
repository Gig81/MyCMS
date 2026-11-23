<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Schema v1 (§5 delle specifiche, docs/01-specifiche.md). SQL esplicito per controllare ENUM, FULLTEXT, collation e ON DELETE.
 *
 * Convenzioni: PK BIGINT UNSIGNED, date DATETIME in UTC, utf8mb4_unicode_ci dichiarata su ogni
 * tabella (il server di produzione ha un default diverso). Le migrazioni successive devono essere
 * solo additive all'interno della stessa major.
 */
final class CreateSchemaV1 extends AbstractMigration
{
    private const TABLE_OPTIONS = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    /** Ordine di creazione: ogni tabella dopo quelle che referenzia. */
    private const TABLES = [
        'users' => <<<'SQL'
            CREATE TABLE users (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                username VARCHAR(50) NOT NULL,
                email VARCHAR(190) NOT NULL,
                display_name VARCHAR(100) NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                role ENUM('admin','registered') NOT NULL DEFAULT 'registered',
                is_blocked TINYINT(1) NOT NULL DEFAULT 0,
                must_change_password TINYINT(1) NOT NULL DEFAULT 0,
                last_login_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_users_username (username),
                UNIQUE KEY uq_users_email (email)
            )
            SQL,
        'sessions' => <<<'SQL'
            CREATE TABLE sessions (
                id VARCHAR(128) NOT NULL,
                user_id BIGINT UNSIGNED NULL,
                data BLOB NOT NULL,
                ip VARCHAR(45) NOT NULL DEFAULT '',
                user_agent VARCHAR(255) NOT NULL DEFAULT '',
                last_activity DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_sessions_last_activity (last_activity),
                KEY idx_sessions_user (user_id),
                CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
            )
            SQL,
        'login_attempts' => <<<'SQL'
            CREATE TABLE login_attempts (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                ip VARCHAR(45) NOT NULL,
                username VARCHAR(190) NOT NULL,
                attempted_at DATETIME NOT NULL,
                success TINYINT(1) NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                KEY idx_login_attempts_ip (ip, attempted_at),
                KEY idx_login_attempts_username (username, attempted_at)
            )
            SQL,
        'password_resets' => <<<'SQL'
            CREATE TABLE password_resets (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id BIGINT UNSIGNED NOT NULL,
                token_hash CHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                used_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_password_resets_token (token_hash),
                KEY idx_password_resets_user (user_id),
                CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
            )
            SQL,
        'categories' => <<<'SQL'
            CREATE TABLE categories (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                parent_id BIGINT UNSIGNED NULL,
                title VARCHAR(200) NOT NULL,
                slug VARCHAR(190) NOT NULL,
                path VARCHAR(512) NOT NULL,
                description_html MEDIUMTEXT NULL,
                access ENUM('public','registered') NOT NULL DEFAULT 'public',
                is_published TINYINT(1) NOT NULL DEFAULT 1,
                ordering INT NOT NULL DEFAULT 0,
                meta_description VARCHAR(300) NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_categories_path (path),
                UNIQUE KEY uq_categories_parent_slug (parent_id, slug),
                CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories (id) ON DELETE RESTRICT
            )
            SQL,
        'articles' => <<<'SQL'
            CREATE TABLE articles (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                category_id BIGINT UNSIGNED NOT NULL,
                title VARCHAR(255) NOT NULL,
                slug VARCHAR(190) NOT NULL,
                intro_html MEDIUMTEXT NOT NULL,
                body_html MEDIUMTEXT NOT NULL,
                status ENUM('draft','published','trashed') NOT NULL DEFAULT 'draft',
                is_featured TINYINT(1) NOT NULL DEFAULT 0,
                access ENUM('public','registered') NOT NULL DEFAULT 'public',
                author_id BIGINT UNSIGNED NULL,
                published_at DATETIME NULL,
                hits INT UNSIGNED NOT NULL DEFAULT 0,
                meta_description VARCHAR(300) NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_articles_category_slug (category_id, slug),
                KEY idx_articles_status_published (status, published_at),
                FULLTEXT KEY ft_articles (title, intro_html, body_html),
                CONSTRAINT fk_articles_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT,
                CONSTRAINT fk_articles_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL
            )
            SQL,
        'tags' => <<<'SQL'
            CREATE TABLE tags (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                title VARCHAR(100) NOT NULL,
                slug VARCHAR(120) NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_tags_slug (slug)
            )
            SQL,
        'article_tag' => <<<'SQL'
            CREATE TABLE article_tag (
                article_id BIGINT UNSIGNED NOT NULL,
                tag_id BIGINT UNSIGNED NOT NULL,
                PRIMARY KEY (article_id, tag_id),
                KEY idx_article_tag_tag (tag_id),
                CONSTRAINT fk_article_tag_article FOREIGN KEY (article_id) REFERENCES articles (id) ON DELETE CASCADE,
                CONSTRAINT fk_article_tag_tag FOREIGN KEY (tag_id) REFERENCES tags (id) ON DELETE CASCADE
            )
            SQL,
        'menu_items' => <<<'SQL'
            CREATE TABLE menu_items (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                parent_id BIGINT UNSIGNED NULL,
                title VARCHAR(200) NOT NULL,
                slug VARCHAR(190) NOT NULL DEFAULT '',
                path VARCHAR(512) NULL,
                type ENUM('home','article','category_blog','category_list','album_index','album','tag','contact','external_url') NOT NULL,
                target_id BIGINT UNSIGNED NULL,
                url VARCHAR(2048) NULL,
                is_published TINYINT(1) NOT NULL DEFAULT 1,
                access ENUM('public','registered') NOT NULL DEFAULT 'public',
                ordering INT NOT NULL DEFAULT 0,
                show_in_nav TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_menu_items_path (path),
                KEY idx_menu_items_parent (parent_id, ordering),
                KEY idx_menu_items_target (type, target_id),
                CONSTRAINT fk_menu_items_parent FOREIGN KEY (parent_id) REFERENCES menu_items (id) ON DELETE RESTRICT
            )
            SQL,
        'media' => <<<'SQL'
            CREATE TABLE media (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                storage_path VARCHAR(255) NOT NULL,
                original_name VARCHAR(255) NOT NULL,
                mime VARCHAR(50) NOT NULL,
                width INT UNSIGNED NOT NULL,
                height INT UNSIGNED NOT NULL,
                bytes INT UNSIGNED NOT NULL,
                variants JSON NOT NULL,
                alt VARCHAR(500) NOT NULL DEFAULT '',
                uploaded_by BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_media_created (created_at),
                CONSTRAINT fk_media_uploaded_by FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE SET NULL
            )
            SQL,
        'albums' => <<<'SQL'
            CREATE TABLE albums (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                title VARCHAR(200) NOT NULL,
                slug VARCHAR(190) NOT NULL,
                description_html MEDIUMTEXT NULL,
                event_date DATE NULL,
                cover_media_id BIGINT UNSIGNED NULL,
                access ENUM('public','registered') NOT NULL DEFAULT 'public',
                is_published TINYINT(1) NOT NULL DEFAULT 1,
                ordering INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_albums_slug (slug),
                CONSTRAINT fk_albums_cover FOREIGN KEY (cover_media_id) REFERENCES media (id) ON DELETE SET NULL
            )
            SQL,
        'album_photos' => <<<'SQL'
            CREATE TABLE album_photos (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                album_id BIGINT UNSIGNED NOT NULL,
                media_id BIGINT UNSIGNED NOT NULL,
                caption VARCHAR(500) NOT NULL DEFAULT '',
                ordering INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_album_photos (album_id, media_id),
                KEY idx_album_photos_order (album_id, ordering),
                CONSTRAINT fk_album_photos_album FOREIGN KEY (album_id) REFERENCES albums (id) ON DELETE CASCADE,
                CONSTRAINT fk_album_photos_media FOREIGN KEY (media_id) REFERENCES media (id) ON DELETE RESTRICT
            )
            SQL,
        'media_usage' => <<<'SQL'
            CREATE TABLE media_usage (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                media_id BIGINT UNSIGNED NOT NULL,
                entity_type VARCHAR(50) NOT NULL,
                entity_id BIGINT UNSIGNED NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_media_usage (media_id, entity_type, entity_id),
                KEY idx_media_usage_entity (entity_type, entity_id),
                CONSTRAINT fk_media_usage_media FOREIGN KEY (media_id) REFERENCES media (id) ON DELETE CASCADE
            )
            SQL,
        'blocks' => <<<'SQL'
            CREATE TABLE blocks (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                title VARCHAR(200) NOT NULL,
                show_title TINYINT(1) NOT NULL DEFAULT 1,
                type ENUM('html','latest_articles','login','social_links') NOT NULL,
                position ENUM('sidebar','footer') NOT NULL DEFAULT 'sidebar',
                config JSON NULL,
                content_html MEDIUMTEXT NULL,
                is_published TINYINT(1) NOT NULL DEFAULT 1,
                ordering INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_blocks_position (position, ordering)
            )
            SQL,
        'contact_messages' => <<<'SQL'
            CREATE TABLE contact_messages (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(200) NOT NULL,
                email VARCHAR(254) NOT NULL,
                subject VARCHAR(300) NOT NULL,
                message TEXT NOT NULL,
                ip VARCHAR(45) NOT NULL DEFAULT '',
                user_agent VARCHAR(255) NOT NULL DEFAULT '',
                status ENUM('new','read','archived','spam') NOT NULL DEFAULT 'new',
                mail_sent TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_contact_messages_status (status, created_at),
                KEY idx_contact_messages_ip (ip, created_at)
            )
            SQL,
        'settings' => <<<'SQL'
            CREATE TABLE settings (
                `key` VARCHAR(100) NOT NULL,
                value JSON NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (`key`)
            )
            SQL,
        'redirects' => <<<'SQL'
            CREATE TABLE redirects (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                source_path VARCHAR(512) NOT NULL,
                target_path VARCHAR(2048) NOT NULL DEFAULT '',
                status_code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
                hits INT UNSIGNED NOT NULL DEFAULT 0,
                last_hit_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_redirects_source (source_path)
            )
            SQL,
        'not_found_log' => <<<'SQL'
            CREATE TABLE not_found_log (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                path VARCHAR(512) NOT NULL,
                referer VARCHAR(2048) NULL,
                hits INT UNSIGNED NOT NULL DEFAULT 1,
                first_seen_at DATETIME NOT NULL,
                last_seen_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_not_found_log_path (path),
                KEY idx_not_found_log_last_seen (last_seen_at)
            )
            SQL,
        'audit_log' => <<<'SQL'
            CREATE TABLE audit_log (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id BIGINT UNSIGNED NULL,
                action VARCHAR(50) NOT NULL,
                entity_type VARCHAR(50) NOT NULL,
                entity_id BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_audit_log_created (created_at),
                KEY idx_audit_log_entity (entity_type, entity_id),
                CONSTRAINT fk_audit_log_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
            )
            SQL,
    ];

    public function up(): void
    {
        foreach (self::TABLES as $sql) {
            $this->execute($sql . ' ' . self::TABLE_OPTIONS);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(array_keys(self::TABLES)) as $table) {
            $this->execute("DROP TABLE IF EXISTS `{$table}`");
        }
    }
}
