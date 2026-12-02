
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_slug_unique` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES (1,'admin','Quản trị hệ thống','Toàn quyền cấu hình hệ thống, tài khoản và phân quyền.','2026-11-23 09:29:55','2026-11-23 09:29:55'),(2,'director','Ban Lãnh Đạo','Tổng Giám đốc / Giám đốc khối, duyệt cấp cao và xem báo cáo toàn công ty.','2026-11-23 09:29:55','2026-11-26 06:58:21'),(3,'hr','Nhân sự (HR)','Quản lý nhân sự, quỹ phép, danh mục và bước duyệt cuối của đơn nghỉ.','2026-11-23 09:29:55','2026-11-23 09:29:55'),(4,'manager','Trưởng ban / Phó ban','Duyệt cấp phòng ban, quản lý đội ngũ trực thuộc.','2026-11-23 09:29:55','2026-11-26 06:58:54'),(5,'leader','Trưởng phòng / phó phòng','Duyệt cấp nhóm, quản lý thành viên trực tiếp.','2026-11-23 09:29:55','2026-11-26 06:59:17'),(6,'employee','Trưởng nhóm / Giám sát','Tạo đơn nghỉ phép, đăng ký OT và theo dõi quỹ phép cá nhân.','2026-11-23 09:29:55','2026-11-26 06:59:40'),(11,'chuyen-vien-nhan-vien','Chuyên viên / Nhân viên','Tạo đơn nghỉ phép, đăng ký OT và theo dõi quỹ phép cá nhân.','2026-11-26 06:59:50','2026-11-30 03:52:31'),(13,'thu-viec-tts','Thử việc','Tạo đơn nghỉ phép, đăng ký OT và theo dõi quỹ phép cá nhân.','2026-11-30 10:26:09','2026-12-02 06:59:04'),(14,'tts','Thực Tập Sinh',NULL,'2026-11-30 10:28:18','2026-12-01 01:31:48');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `permission_role`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `permission_role` (
  `role_id` bigint(20) unsigned NOT NULL,
  `permission_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`role_id`,`permission_id`),
  KEY `permission_role_permission_id_foreign` (`permission_id`),
  CONSTRAINT `permission_role_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `permission_role_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `permission_role` WRITE;
/*!40000 ALTER TABLE `permission_role` DISABLE KEYS */;
INSERT INTO `permission_role` VALUES (1,1),(1,2),(1,3),(1,4),(1,5),(1,6),(1,7),(1,8),(1,9),(1,11),(1,12),(1,14),(1,19),(1,20),(1,23),(1,24),(1,25),(1,26),(1,27),(1,28),(1,29),(1,30),(1,31),(1,32),(1,33),(1,34),(1,35),(1,36),(1,37),(1,38),(1,39),(1,40),(1,41),(1,42),(1,43),(1,44),(1,45),(1,46),(1,47),(1,48),(1,49),(1,50),(1,51),(1,52),(1,53),(1,54),(1,55),(1,56),(2,1),(2,2),(2,3),(2,4),(2,5),(2,7),(2,8),(2,11),(2,12),(2,14),(2,19),(2,20),(2,23),(2,24),(2,25),(2,35),(2,40),(2,45),(3,1),(3,2),(3,3),(3,4),(3,5),(3,6),(3,7),(3,8),(3,9),(3,11),(3,12),(3,14),(3,19),(3,20),(3,24),(3,25),(3,26),(3,28),(3,29),(3,30),(3,31),(3,32),(3,33),(3,34),(3,35),(3,36),(3,37),(3,38),(3,39),(3,40),(3,41),(3,42),(3,43),(3,44),(3,45),(3,46),(3,47),(3,48),(3,53),(3,54),(3,55),(3,56),(4,1),(4,2),(4,3),(4,4),(4,5),(4,7),(4,8),(4,11),(4,12),(4,14),(4,19),(4,24),(4,25),(4,35),(4,40),(4,45),(5,1),(5,2),(5,3),(5,4),(5,5),(5,7),(5,8),(5,11),(5,12),(5,24),(5,25),(6,1),(6,2),(6,3),(6,4),(6,7),(6,11),(6,12),(6,14),(6,24),(6,25),(6,35),(6,40),(6,45),(11,1),(11,2),(11,3),(11,4),(11,7),(11,11),(11,12),(11,14),(11,24),(11,25),(11,35),(11,40),(11,45),(13,1),(13,2),(13,3),(13,4),(13,7),(13,11),(13,14),(13,24),(13,25),(13,35),(13,40),(13,45),(14,1),(14,2),(14,3),(14,4),(14,7),(14,11),(14,14),(14,24),(14,25),(14,35),(14,40),(14,45);
/*!40000 ALTER TABLE `permission_role` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

