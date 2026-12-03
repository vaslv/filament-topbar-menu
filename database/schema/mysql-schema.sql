-- Static-analysis schema of the menu table, for Larastan (phpstan.neon.dist).
-- The table is created by MenuTableSchema::ensure(), which Larastan cannot read;
-- SchemaDumpTest keeps the column list in step with it. MySQL dialect: the one
-- Larastan's parser reads. Not shipped (.gitattributes) and not loaded by migrate.
CREATE TABLE `filament_topbar_menu_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` bigint unsigned DEFAULT NULL,
  `label` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'url',
  `url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `route` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `route_parameters` json DEFAULT NULL,
  `target` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '_self',
  `icon` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `favicon_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `favicon_data` mediumtext COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort` int NOT NULL DEFAULT '0',
  `visibility` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `filament_topbar_menu_items_parent_id_is_active_sort_index` (`parent_id`,`is_active`,`sort`),
  CONSTRAINT `filament_topbar_menu_items_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `filament_topbar_menu_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
