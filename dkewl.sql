-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- 主机： localhost
-- 生成日期： 2025-10-20 13:05:17
-- 服务器版本： 5.7.44-log
-- PHP 版本： 7.4.33

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- 数据库： `www_dkym_cn`
--

DELIMITER $$
--
-- 存储过程
--
$$

$$

$$

$$

$$

$$

CREATE DEFINER=`www_dkym_cn`@`localhost` PROCEDURE `cleanup_security_data` ()   BEGIN
    
    DELETE FROM `login_attempts` WHERE `attempt_time` < DATE_SUB(NOW(), INTERVAL 24 HOUR);
    
    
    DELETE FROM `rate_limits` WHERE `created_at` < DATE_SUB(NOW(), INTERVAL 1 HOUR);
    
    
    DELETE FROM `security_events` WHERE `created_at` < DATE_SUB(NOW(), INTERVAL 30 DAY);
    
    
    DELETE FROM `sessions` WHERE `expires_at` < NOW();
    
    
    DELETE FROM `file_upload_security` WHERE `upload_time` < DATE_SUB(NOW(), INTERVAL 90 DAY);
    
    SELECT '安全数据清理完成' AS result;
END$$

$$

$$

$$

$$

$$

$$

$$

$$

$$

$$

CREATE DEFINER=`www_dkym_cn`@`localhost` PROCEDURE `DeleteDirectoryRecursive` (IN `p_directory_id` INT, IN `p_member_id` INT)   BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE child_id INT;
    DECLARE cur CURSOR FOR 
        SELECT id FROM member_directories 
        WHERE parent_id = p_directory_id AND member_id = p_member_id;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;
    
    -- 删除子目录
    OPEN cur;
    read_loop: LOOP
        FETCH cur INTO child_id;
        IF done THEN
            LEAVE read_loop;
        END IF;
        
        CALL DeleteDirectoryRecursive(child_id, p_member_id);
    END LOOP;
    CLOSE cur;
    
    -- 删除目录下的文件
    DELETE FROM files WHERE directory_id = p_directory_id AND member_id = p_member_id;
    
    -- 删除目录本身
    DELETE FROM member_directories WHERE id = p_directory_id AND member_id = p_member_id;
END$$

$$

$$

$$

CREATE DEFINER=`www_dkym_cn`@`localhost` PROCEDURE `GetDirectoryDepth` (IN `p_directory_id` INT, IN `p_member_id` INT, OUT `p_depth` INT)   BEGIN
    DECLARE current_id INT;
    DECLARE current_parent_id INT;
    
    SET p_depth = 0;
    SET current_id = p_directory_id;
    
    WHILE current_id > 0 DO
        SELECT parent_id INTO current_parent_id
        FROM member_directories 
        WHERE id = current_id AND member_id = p_member_id;
        
        IF current_parent_id IS NOT NULL THEN
            SET p_depth = p_depth + 1;
            SET current_id = current_parent_id;
        ELSE
            SET current_id = 0;
        END IF;
    END WHILE;
END$$

CREATE DEFINER=`www_dkym_cn`@`localhost` PROCEDURE `GetDirectoryPath` (IN `p_directory_id` INT, IN `p_member_id` INT)   BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE current_id INT;
    DECLARE current_name VARCHAR(50);
    DECLARE current_parent_id INT;
    
    -- 创建临时表存储路径
    DROP TEMPORARY TABLE IF EXISTS temp_path;
    CREATE TEMPORARY TABLE temp_path (
        id INT,
        name VARCHAR(50),
        level INT
    );
    
    SET current_id = p_directory_id;
    
    -- 递归获取路径
    WHILE current_id > 0 DO
        SELECT id, name, parent_id INTO current_id, current_name, current_parent_id
        FROM member_directories 
        WHERE id = current_id AND member_id = p_member_id;
        
        IF current_id IS NOT NULL THEN
            INSERT INTO temp_path (id, name, level) VALUES (current_id, current_name, 0);
            SET current_id = current_parent_id;
        ELSE
            SET current_id = 0;
        END IF;
    END WHILE;
    
    -- 返回路径（从根到叶子）
    SELECT id, name FROM temp_path ORDER BY level DESC;
    
    DROP TEMPORARY TABLE temp_path;
END$$

CREATE DEFINER=`www_dkym_cn`@`localhost` PROCEDURE `GetDirectoryShareContent` (IN `p_directory_id` INT, IN `p_member_id` INT, IN `p_include_subdirectories` TINYINT)   BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE child_id INT;
    DECLARE cur CURSOR FOR 
        SELECT id FROM member_directories 
        WHERE parent_id = p_directory_id AND member_id = p_member_id;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;
    
    -- 创建临时表存储所有文件
    DROP TEMPORARY TABLE IF EXISTS temp_share_files;
    CREATE TEMPORARY TABLE temp_share_files (
        id INT,
        original_name VARCHAR(255),
        filesize BIGINT,
        file_path VARCHAR(500),
        directory_id INT,
        directory_name VARCHAR(50),
        upload_time TIMESTAMP,
        download_count INT DEFAULT 0
    );
    
    -- 获取当前目录下的文件
    INSERT INTO temp_share_files (id, original_name, filesize, file_path, directory_id, directory_name, upload_time, download_count)
    SELECT 
        f.id, f.original_name, f.filesize, f.file_path, 
        f.directory_id, md.name, f.upload_time, f.download_count
    FROM files f
    LEFT JOIN member_directories md ON f.directory_id = md.id
    WHERE f.member_id = p_member_id AND f.directory_id = p_directory_id;
    
    -- 如果需要包含子目录，递归获取
    IF p_include_subdirectories = 1 THEN
        SET done = FALSE;
        OPEN cur;
        read_loop: LOOP
            FETCH cur INTO child_id;
            IF done THEN
                LEAVE read_loop;
            END IF;
            
            -- 递归获取子目录文件
            INSERT INTO temp_share_files (id, original_name, filesize, file_path, directory_id, directory_name, upload_time, download_count)
            SELECT 
                f.id, f.original_name, f.filesize, f.file_path, 
                f.directory_id, md.name, f.upload_time, f.download_count
            FROM files f
            LEFT JOIN member_directories md ON f.directory_id = md.id
            WHERE f.member_id = p_member_id AND f.directory_id = child_id;
            
        END LOOP;
        CLOSE cur;
    END IF;
    
    -- 返回结果
    SELECT * FROM temp_share_files ORDER BY directory_name, original_name;
    
    -- 清理临时表
    DROP TEMPORARY TABLE temp_share_files;
END$$

CREATE DEFINER=`www_dkym_cn`@`localhost` PROCEDURE `GetDirectoryShareTree` (IN `p_directory_id` INT, IN `p_member_id` INT)   BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE child_id INT;
    DECLARE cur CURSOR FOR 
        SELECT id FROM member_directories 
        WHERE parent_id = p_directory_id AND member_id = p_member_id;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;
    
    -- 创建临时表存储目录树
    DROP TEMPORARY TABLE IF EXISTS temp_share_tree;
    CREATE TEMPORARY TABLE temp_share_tree (
        id INT,
        name VARCHAR(50),
        parent_id INT,
        level INT,
        file_count INT DEFAULT 0,
        subdirectory_count INT DEFAULT 0
    );
    
    -- 获取当前目录信息
    INSERT INTO temp_share_tree (id, name, parent_id, level, file_count, subdirectory_count)
    SELECT 
        md.id, md.name, md.parent_id, 0,
        (SELECT COUNT(*) FROM files WHERE directory_id = md.id AND member_id = p_member_id),
        (SELECT COUNT(*) FROM member_directories WHERE parent_id = md.id AND member_id = p_member_id)
    FROM member_directories md
    WHERE md.id = p_directory_id AND md.member_id = p_member_id;
    
    -- 递归获取子目录
    SET done = FALSE;
    OPEN cur;
    read_loop: LOOP
        FETCH cur INTO child_id;
        IF done THEN
            LEAVE read_loop;
        END IF;
        
        -- 递归调用获取子目录树
        INSERT INTO temp_share_tree (id, name, parent_id, level, file_count, subdirectory_count)
        SELECT 
            md.id, md.name, md.parent_id, 1,
            (SELECT COUNT(*) FROM files WHERE directory_id = md.id AND member_id = p_member_id),
            (SELECT COUNT(*) FROM member_directories WHERE parent_id = md.id AND member_id = p_member_id)
        FROM member_directories md
        WHERE md.id = child_id AND md.member_id = p_member_id;
        
    END LOOP;
    CLOSE cur;
    
    -- 返回结果
    SELECT * FROM temp_share_tree ORDER BY level, name;
    
    -- 清理临时表
    DROP TEMPORARY TABLE temp_share_tree;
END$$

$$

$$

$$

$$

$$

$$

$$

$$

$$

$$

$$

DELIMITER ;

-- --------------------------------------------------------

--
-- 表的结构 `access_tokens`
--

CREATE TABLE `access_tokens` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token_hash` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- 转存表中的数据 `access_tokens`
--

INSERT INTO `access_tokens` (`id`, `user_id`, `token_hash`, `expires_at`, `created_at`) VALUES
(13, 2, '7c35756d5dfd9bc399850aad71938139', '2025-08-02 17:29:59', '2025-07-03 17:29:59'),
(20, 1, '9c0ae4817ebdf18bcbeee7aca88d6d07', '2025-11-04 14:11:16', '2025-10-05 14:11:16'),
(21, 4, '1dc654cd942b84978498b68eec1f522d', '2025-11-04 14:12:50', '2025-10-05 14:12:50'),
(22, 1, '6ac1d9119fb3e855d2356b6ec858d652', '2025-11-19 12:53:40', '2025-10-20 12:53:40');

-- --------------------------------------------------------

--
-- 表的结构 `invite_codes`
--

CREATE TABLE `invite_codes` (
  `id` int(11) NOT NULL,
  `code` varchar(5) NOT NULL,
  `created_by` int(11) NOT NULL,
  `used_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `used_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- 转存表中的数据 `invite_codes`
--

INSERT INTO `invite_codes` (`id`, `code`, `created_by`, `used_by`, `created_at`, `used_at`) VALUES
(1, 'msM86', 1, 2, '2025-07-03 09:28:40', '2025-07-03 17:29:38'),
(2, '7pdwE', 1, 3, '2025-07-03 10:26:32', '2025-07-03 18:27:31'),
(3, '8yLbN', 1, 4, '2025-10-05 06:12:01', '2025-10-05 14:12:38'),
(4, 'Eg1j6', 1, NULL, '2025-10-20 05:00:26', NULL);

-- --------------------------------------------------------

--
-- 表的结构 `shortlinks`
--

CREATE TABLE `shortlinks` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `long_url` text NOT NULL,
  `short_code` varchar(30) NOT NULL,
  `expires_at` datetime DEFAULT NULL,
  `clicks` int(11) DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- 转存表中的数据 `shortlinks`
--

INSERT INTO `shortlinks` (`id`, `user_id`, `long_url`, `short_code`, `expires_at`, `clicks`, `created_at`, `updated_at`) VALUES
(1, 1, '#', 'jZTQF4', NULL, 2, '2025-07-02 08:18:40', '2025-07-02 08:18:40'),
(2, 1, '#', 'OPDdQvQY3xaSajn6CIA5iw', NULL, 1, '2025-07-02 12:33:54', '2025-07-02 12:33:54'),
(3, 1, '#', 'lUw47t', NULL, 2, '2025-07-03 09:57:02', '2025-07-03 09:57:02'),
(4, 1, '#', 'xifjsucdddxx', NULL, 75, '2025-07-04 13:53:44', '2025-07-04 13:53:44'),
(5, 1, '#', 'wfbfdrwhvi', NULL, 12, '2025-07-23 18:24:07', '2025-07-23 18:24:07'),
(6, 1, '#', 'rRaA5q', '2026-12-09 12:30:30', 0, '2025-10-20 12:55:05', '2025-10-20 12:55:05'),
(7, 1, '#', 'rkt8jf', '2026-12-09 12:30:30', 1, '2025-10-20 12:55:24', '2025-10-20 12:55:24'),
(8, 1, '#/', '1KcCbQ', '2026-12-09 12:31:30', 1, '2025-10-20 12:59:49', '2025-10-20 12:59:49');

-- --------------------------------------------------------

--
-- 表的结构 `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `uid` varchar(6) NOT NULL,
  `is_admin` tinyint(1) DEFAULT '0',
  `is_banned` tinyint(1) DEFAULT '0',
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- 转存表中的数据 `users`
--

INSERT INTO `users` (`id`, `username`, `password_hash`, `uid`, `is_admin`, `is_banned`, `created_at`) VALUES
(1, 'admin', '$2y$10$h/P5GBBqOJb/04ZTih/eVOz732PFM9GCG0.OwGXec7zzGC7DT/MSa', '0810a7', 1, 0, '2025-07-02 08:17:25'),
(2, 'xiaochen666', '$2y$10$/ZHyJifJXtaZGjqGFzRTA.C6VowdUMItNWIDelr45A4a8wumqV4bO', '5rTk8G', 0, 0, '2025-07-03 17:29:38'),
(3, 'xiaochen999', '$2y$10$F8kelonaUZew6.M4GPWcSurMBSz1XAkhYcuZFcO5zpkurNXadjLY.', 'uh4TbZ', 0, 0, '2025-07-03 18:27:31'),
(4, 'xmzyw', '$2y$10$nK2b9WeUgfmEc6iM/6rXcOKd4Yt4Ev2c0Y047hfm8xkwq4supAY96', 'Rt5bvk', 0, 0, '2025-10-05 14:12:38');

--
-- 转储表的索引
--

--
-- 表的索引 `access_tokens`
--
ALTER TABLE `access_tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token_hash` (`token_hash`),
  ADD KEY `user_id` (`user_id`);

--
-- 表的索引 `invite_codes`
--
ALTER TABLE `invite_codes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `used_by` (`used_by`);

--
-- 表的索引 `shortlinks`
--
ALTER TABLE `shortlinks`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_short_code` (`user_id`,`short_code`);

--
-- 表的索引 `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `uid` (`uid`);

--
-- 在导出的表使用AUTO_INCREMENT
--

--
-- 使用表AUTO_INCREMENT `access_tokens`
--
ALTER TABLE `access_tokens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- 使用表AUTO_INCREMENT `invite_codes`
--
ALTER TABLE `invite_codes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- 使用表AUTO_INCREMENT `shortlinks`
--
ALTER TABLE `shortlinks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- 使用表AUTO_INCREMENT `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- 限制导出的表
--

--
-- 限制表 `access_tokens`
--
ALTER TABLE `access_tokens`
  ADD CONSTRAINT `access_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- 限制表 `invite_codes`
--
ALTER TABLE `invite_codes`
  ADD CONSTRAINT `invite_codes_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `invite_codes_ibfk_2` FOREIGN KEY (`used_by`) REFERENCES `users` (`id`);

--
-- 限制表 `shortlinks`
--
ALTER TABLE `shortlinks`
  ADD CONSTRAINT `shortlinks_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
