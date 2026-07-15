-- ══════════════════════════════════════════════════════════════
--  HorizonStore — Aparans / Koulè Tèm (Seller + Admin)
--  Kreye yon sèl liy paramèt ki kontwole koulè prensipal yo
--  itilize nan sidebar/bouton/kat prensipal yo nan toulède
--  dashboard Vandè ak Admin.
-- ══════════════════════════════════════════════════════════════

CREATE TABLE IF NOT EXISTS `site_appearance` (
  `id` INT NOT NULL,
  `brand_dark` VARCHAR(7) NOT NULL DEFAULT '#0f172a',
  `brand_light` VARCHAR(7) NOT NULL DEFAULT '#2563eb',
  `updated_by` VARCHAR(64) DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Yon sèl liy (id=1) kenbe valè aktyèl yo. Default yo se egzakteman
-- menm koulè ki te deja la a, kidonk anyen pa chanje vizyèlman
-- toutotan pèsonn pa soumèt fòm "Aparans" nan admin.
INSERT INTO `site_appearance` (`id`, `brand_dark`, `brand_light`)
VALUES (1, '#0f172a', '#2563eb')
ON DUPLICATE KEY UPDATE id = id;