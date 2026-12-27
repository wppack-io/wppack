<?php

/*
 * This file is part of the WPPack package.
 *
 * (c) Tsuyoshi Tsurushima
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

// Queries of the kind that the plugins named send, on tables made up for this
// test, in the order they are run; the rows are those of MySQL 8.4. A query
// that returns none has null.
return [
    'tables' => [
        'posts' => 'ID bigint unsigned NOT NULL AUTO_INCREMENT, post_title text NOT NULL, post_type varchar(20) NOT NULL DEFAULT \'post\', post_status varchar(20) NOT NULL DEFAULT \'publish\', post_parent bigint unsigned NOT NULL DEFAULT 0, post_date datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\', menu_order int NOT NULL DEFAULT 0, PRIMARY KEY (ID), KEY type_status (post_type, post_status)',
        'postmeta' => 'meta_id bigint unsigned NOT NULL AUTO_INCREMENT, post_id bigint unsigned NOT NULL DEFAULT 0, meta_key varchar(191) DEFAULT NULL, meta_value longtext, PRIMARY KEY (meta_id), KEY post_id (post_id)',
        'comments' => 'comment_ID bigint unsigned NOT NULL AUTO_INCREMENT, comment_post_ID bigint unsigned NOT NULL DEFAULT 0, comment_approved varchar(20) NOT NULL DEFAULT \'1\', PRIMARY KEY (comment_ID)',
        'options' => 'option_id bigint unsigned NOT NULL AUTO_INCREMENT, option_name varchar(191) NOT NULL DEFAULT \'\', option_value longtext NOT NULL, PRIMARY KEY (option_id), UNIQUE KEY option_name (option_name)',
        'tickets' => 'ticket_id bigint unsigned NOT NULL AUTO_INCREMENT, holder bigint unsigned NOT NULL, uses_left varchar(9) DEFAULT NULL, valid_until datetime DEFAULT NULL, used bigint unsigned NOT NULL DEFAULT 0, PRIMARY KEY (ticket_id)',
        'items' => 'item_id bigint unsigned NOT NULL AUTO_INCREMENT, basket bigint unsigned NOT NULL, kind varchar(20) NOT NULL DEFAULT \'\', PRIMARY KEY (item_id)',
        'itemmeta' => 'meta_id bigint unsigned NOT NULL AUTO_INCREMENT, item_id bigint unsigned NOT NULL, meta_key varchar(191) DEFAULT NULL, meta_value longtext, PRIMARY KEY (meta_id)',
        'lookup' => 'item_id bigint unsigned NOT NULL, low decimal(19,4) DEFAULT NULL, high decimal(19,4) DEFAULT NULL, stock double DEFAULT NULL, PRIMARY KEY (item_id)',
        'hits' => 'id int unsigned NOT NULL AUTO_INCREMENT, atTime double(17,6) NOT NULL, statusCode int NOT NULL DEFAULT 200, userAgent text, PRIMARY KEY (id)',
        'limits' => 'slot_id bigint unsigned NOT NULL AUTO_INCREMENT, slot varchar(50) NOT NULL, expires bigint unsigned NOT NULL, remaining smallint NOT NULL DEFAULT 0, PRIMARY KEY (slot_id), UNIQUE KEY slot (slot)',
        'commentnotes' => 'note_id bigint unsigned NOT NULL AUTO_INCREMENT, comment_id bigint unsigned NOT NULL, note varchar(40) NOT NULL DEFAULT \'\', PRIMARY KEY (note_id)',
        'plans' => 'plan_id bigint unsigned NOT NULL AUTO_INCREMENT, holder bigint unsigned NOT NULL, price varchar(16) NOT NULL DEFAULT \'\', starts datetime NOT NULL, note text NOT NULL, place int DEFAULT "2" NOT NULL, coupon varchar(20) DEFAULT NULL, code_id varchar(20) NOT NULL DEFAULT \'\', PRIMARY KEY (plan_id), KEY note (note(20))',
        'events' => 'ID bigint unsigned NOT NULL AUTO_INCREMENT, code char(8) NOT NULL DEFAULT \'\', start datetime NOT NULL, end datetime NOT NULL, flag smallint DEFAULT NULL, PRIMARY KEY (ID)',
        'feed_posts' => 'record_id bigint unsigned NOT NULL AUTO_INCREMENT, feed_id varchar(1000) NOT NULL DEFAULT \'\', media_id varchar(1000) NOT NULL DEFAULT \'\', PRIMARY KEY (record_id)',
        'queue' => 'job_id bigint unsigned NOT NULL AUTO_INCREMENT, state varchar(20) NOT NULL, claim_id bigint unsigned NOT NULL DEFAULT 0, due datetime DEFAULT NULL, tries int NOT NULL DEFAULT 0, PRIMARY KEY (job_id)',
    ],
    'rows' => [
        'INSERT INTO wpt_d_posts (post_title, post_type, post_status, post_parent, post_date, menu_order) VALUES (\'Mug\', \'ware\', \'publish\', 0, \'2024-03-01 09:00:00\', 2), (\'Plate\', \'ware\', \'publish\', 0, \'2024-03-05 10:00:00\', 1), (\'Blue mug\', \'ware_kind\', \'publish\', 1, \'2024-03-02 11:00:00\', 0), (\'Picture\', \'attachment\', \'inherit\', 1, \'2024-03-03 12:00:00\', 0), (\'Fair\', \'gathering\', \'publish\', 0, \'2024-02-01 00:00:00\', 0)',
        'INSERT INTO wpt_d_postmeta (post_id, meta_key, meta_value) VALUES (1, \'_cost\', \'12.50\'), (2, \'_cost\', \'8\'), (3, \'_cost\', \'\'), (1, \'_image\', \'4\'), (2, \'_image\', \'\'), (1, \'_left\', \'7\'), (2, \'_left\', NULL), (5, \'_starts\', \'2024-06-01 18:00:00\'), (5, \'_lasts\', \'5400\'), (5, \'_ends\', \'\'), (1, \'_seen\', \'1709280000\'), (3, \'_seen\', \'never\')',
        'INSERT INTO wpt_d_comments (comment_post_ID, comment_approved) VALUES (1, \'1\'), (1, \'spam\'), (2, \'0\'), (2, \'1\')',
        'INSERT INTO wpt_d_options (option_name, option_value) VALUES (\'counter\', \'41\'), (\'setup\', \'0\'), (\'label\', \'"quoted" text\')',
        'INSERT INTO wpt_d_tickets (holder, uses_left, valid_until, used) VALUES (1, \'3\', NULL, 0), (1, \'\', \'2024-12-31 00:00:00\', 5), (2, \'0\', \'2024-01-01 00:00:00\', 9), (2, \'10\', \'2030-01-01 00:00:00\', 1)',
        'INSERT INTO wpt_d_items (basket, kind) VALUES (1, \'line\'), (1, \'fee\'), (2, \'line\')',
        'INSERT INTO wpt_d_itemmeta (item_id, meta_key, meta_value) VALUES (1, \'ware\', \'1\'), (1, \'sum\', \'25.00\'), (1, \'number\', \'2\'), (2, \'sum\', \'3.5\'), (3, \'ware\', \'2\'), (3, \'sum\', \'8\'), (3, \'number\', \'1\')',
        'INSERT INTO wpt_d_lookup (item_id) VALUES (1), (2), (3)',
        'INSERT INTO wpt_d_hits (atTime, statusCode, userAgent) VALUES (1709280000.5, 404, \'curl\'), (1709283600, 200, \'Mozilla\'), (1709366400.25, 200, NULL)',
        'INSERT INTO wpt_d_commentnotes (comment_id, note) VALUES (1, \'sent\'), (4, \'sent\'), (77, \'orphan\')',
        'INSERT INTO wpt_d_plans (holder, price, starts, note, place, coupon, code_id) VALUES (1, \'12.50\', \'2024-03-01 00:30:00\', \'img/a.png\', 5, \'x\', \'1\'), (2, \'8\', \'2024-07-01 12:00:00\', \'img/b.png\', 3, \'x\', \'12\'), (2, \'\', \'2024-12-31 18:00:00\', \'img/c.png\', 4, NULL, \'new\')',
        'INSERT INTO wpt_d_events (code, start, end, flag) VALUES (\'ab\', \'2024-01-01 09:00:00\', \'2024-01-01 10:00:00\', 0), (\'cd\', \'2024-02-01 09:00:00\', \'2024-02-01 12:00:00\', 1), (\'ef\', \'2025-03-01 09:00:00\', \'2025-03-02 09:00:00\', NULL)',
        'INSERT INTO wpt_d_feed_posts (feed_id, media_id) VALUES (\'1\', \'a1\'), (\'12\', \'b2\'), (\'x\', \'c3\')',
        'INSERT INTO wpt_d_queue (state, due) VALUES (\'waiting\', \'2024-03-01 00:00:00\'), (\'waiting\', \'2024-03-02 00:00:00\'), (\'done\', NULL), (\'waiting\', \'2024-03-03 00:00:00\')',
    ],
    'column names by another case (bbPress, Ninja Forms, WooCommerce)' => [
        [
            'SELECT id FROM wpt_d_posts WHERE post_type = \'ware\' ORDER BY id DESC',
            [],
            [['id' => '2'], ['id' => '1']],
        ],
        [
            'SELECT p.id, p.post_title FROM wpt_d_posts p LEFT JOIN wpt_d_postmeta m ON p.id = m.post_id AND m.meta_key = \'_cost\' WHERE m.meta_value <> \'\' ORDER BY p.id',
            [],
            [['id' => '1', 'post_title' => 'Mug'], ['id' => '2', 'post_title' => 'Plate']],
        ],
        [
            'SELECT comment_id, comment_post_id FROM wpt_d_comments WHERE comment_post_id = %d ORDER BY comment_id',
            [2],
            [['comment_id' => '3', 'comment_post_id' => '2'], ['comment_id' => '4', 'comment_post_id' => '2']],
        ],
        [
            'SELECT (SELECT COUNT(*) FROM wpt_d_comments c WHERE c.comment_post_id = p.ID) AS total, p.ID AS id FROM wpt_d_posts p WHERE p.post_parent = 0 ORDER BY id',
            [],
            [['total' => '2', 'id' => '1'], ['total' => '2', 'id' => '2'], ['total' => '0', 'id' => '5']],
        ],
        [
            'SELECT STATUSCODE AS code, COUNT(*) AS n FROM wpt_d_hits GROUP BY STATUSCODE ORDER BY code',
            [],
            [['code' => '200', 'n' => '2'], ['code' => '404', 'n' => '1']],
        ],
    ],
    'text in double quotes (Elementor, Yoast SEO, WPForms)' => [
        [
            'SELECT `post_id` FROM `wpt_d_postmeta` WHERE `meta_key` = "_cost" AND meta_value <> "" ORDER BY post_id',
            [],
            [['post_id' => '1'], ['post_id' => '2']],
        ],
        [
            'SELECT option_name FROM wpt_d_options WHERE option_value LIKE \'%"quoted"%\'',
            [],
            [['option_name' => 'label']],
        ],
        [
            'SELECT option_name AS n FROM wpt_d_options WHERE option_name IN ("label", \'setup\') AND option_value != "it\'s" ORDER BY 1',
            [],
            [['n' => 'label'], ['n' => 'setup']],
        ],
        [
            'SELECT CONCAT(post_title, " ", %s) AS t FROM wpt_d_posts WHERE post_status = "%1$s" AND ID = 4',
            ['inherit'],
            [['t' => 'Picture inherit']],
        ],
        [
            'SELECT %i FROM %i WHERE %i = "%s"',
            ['option_value', 'wpt_d_options', 'option_name', 'label'],
            [['option_value' => '"quoted" text']],
        ],
    ],
    'meta values as keys of other tables (WooCommerce, The Events Calendar)' => [
        [
            'SELECT i.post_title AS image FROM wpt_d_postmeta m JOIN wpt_d_posts i ON i.ID = m.meta_value WHERE m.meta_key = \'_image\'',
            [],
            [['image' => 'Picture']],
        ],
        [
            'SELECT ID FROM wpt_d_posts WHERE ID IN (SELECT meta_value FROM wpt_d_postmeta WHERE meta_key = %s)',
            ['_image'],
            [['ID' => '4']],
        ],
        [
            'SELECT ID FROM wpt_d_posts WHERE post_type = \'attachment\' AND ID NOT IN (SELECT DISTINCT meta_value FROM wpt_d_postmeta WHERE meta_key = \'_image\')',
            [],
            [],
        ],
        [
            'SELECT post_id FROM wpt_d_postmeta WHERE meta_key = \'_image\' AND meta_value IN (SELECT ID FROM wpt_d_posts)',
            [],
            [['post_id' => '1']],
        ],
        [
            'SELECT post_id FROM wpt_d_postmeta WHERE meta_key = \'_cost\' AND meta_value IN (8, 12.5) ORDER BY post_id',
            [],
            [['post_id' => '1'], ['post_id' => '2']],
        ],
        [
            'SELECT p.ID FROM wpt_d_posts p JOIN wpt_d_postmeta m ON m.post_id = p.ID AND m.meta_key = \'_starts\' WHERE p.post_date < m.meta_value',
            [],
            [['ID' => '5']],
        ],
    ],
    'totals of meta values (Easy Digital Downloads, WooCommerce)' => [
        [
            'SELECT i.basket, SUM(CASE WHEN m.meta_key = \'sum\' THEN m.meta_value ELSE 0 END) AS total, MAX(CASE WHEN m.meta_key = \'number\' THEN m.meta_value END) AS number FROM wpt_d_items i JOIN wpt_d_itemmeta m ON m.item_id = i.item_id GROUP BY i.basket ORDER BY total DESC',
            [],
            [['basket' => '1', 'total' => '28.5', 'number' => '2'], ['basket' => '2', 'total' => '8', 'number' => '1']],
        ],
        [
            'SELECT SUM(IF(meta_key = \'sum\', meta_value, 0)) AS a, ROUND(AVG(meta_value), 2) AS b, SUM(meta_value * 2) AS c FROM wpt_d_itemmeta WHERE meta_key = \'sum\'',
            [],
            [['a' => '36.5', 'b' => '12.17', 'c' => '73']],
        ],
        [
            'SELECT COALESCE(MAX(meta_value), 0) AS m FROM wpt_d_postmeta WHERE meta_key = \'_left\' AND post_id = %d',
            [2],
            [['m' => '0']],
        ],
        [
            'SELECT COALESCE(SUM(meta_value), 0) AS m FROM wpt_d_postmeta WHERE meta_key = %s',
            ['none'],
            [['m' => '0']],
        ],
        [
            'SELECT ID, IFNULL(m.meta_value, \'none\') AS v, IF(m.meta_value > 0, m.meta_value, 0) AS w, COALESCE(m.meta_id, \'-\') AS x FROM wpt_d_posts LEFT JOIN wpt_d_postmeta m ON m.post_id = ID AND m.meta_key = \'_left\' WHERE post_type = \'ware\' ORDER BY ID',
            [],
            [['ID' => '1', 'v' => '7', 'w' => '7', 'x' => '6'], ['ID' => '2', 'v' => 'none', 'w' => '0', 'x' => '7']],
        ],
        [
            'SELECT MIN(meta_value + 0) AS low, MAX(CAST(meta_value AS DECIMAL(10,2))) AS high, ROUND(meta_value, 1) AS one FROM wpt_d_postmeta WHERE meta_key = \'_cost\' AND post_id = 1 GROUP BY post_id',
            [],
            [['low' => '12.5', 'high' => '12.50', 'one' => '12.5']],
        ],
    ],
    'dates in meta values (Easy Digital Downloads, The Events Calendar)' => [
        [
            'SELECT post_id, FROM_UNIXTIME(meta_value, \'%%Y\') AS y FROM wpt_d_postmeta WHERE meta_key = \'_seen\' ORDER BY post_id',
            [],
            [['post_id' => '1', 'y' => '2024'], ['post_id' => '3', 'y' => '1970']],
        ],
        [
            'SELECT DATE_ADD(s.meta_value, INTERVAL l.meta_value SECOND) AS ends FROM wpt_d_postmeta s JOIN wpt_d_postmeta l ON l.post_id = s.post_id AND l.meta_key = \'_lasts\' WHERE s.meta_key = \'_starts\'',
            [],
            [['ends' => '2024-06-01 19:30:00']],
        ],
        [
            'SELECT DATE_FORMAT(meta_value, \'%%d.%%m. %%H:%%i\') AS f, TIMESTAMPDIFF(DAY, \'2024-05-01\', meta_value) AS d FROM wpt_d_postmeta WHERE meta_key = %s',
            ['_starts'],
            [['f' => '01.06. 18:00', 'd' => '31']],
        ],
        [
            'UPDATE wpt_d_postmeta e INNER JOIN wpt_d_postmeta s ON (e.post_id = s.post_id AND s.meta_key = \'_starts\') INNER JOIN wpt_d_postmeta l ON (e.post_id = l.post_id AND l.meta_key = \'_lasts\') SET e.meta_value = DATE_ADD(s.meta_value, INTERVAL l.meta_value SECOND) WHERE e.meta_key = \'_ends\' AND e.meta_value = \'\'',
            [],
            null,
        ],
        [
            'SELECT meta_value FROM wpt_d_postmeta WHERE meta_key = \'_ends\'',
            [],
            [['meta_value' => '2024-06-01 19:30:00']],
        ],
    ],
    'numbers in text columns (WooCommerce downloads)' => [
        [
            'SELECT ticket_id FROM wpt_d_tickets WHERE (uses_left > 0 OR uses_left = \'\') AND (valid_until IS NULL OR valid_until >= %s OR valid_until = \'0000-00-00 00:00:00\') ORDER BY ticket_id',
            ['2024-06-01'],
            [['ticket_id' => '1'], ['ticket_id' => '2'], ['ticket_id' => '4']],
        ],
        [
            'UPDATE wpt_d_tickets SET used = used + 1, uses_left = IF(uses_left = \'\', \'\', GREATEST(0, uses_left - 1)) WHERE holder = %d',
            [1],
            null,
        ],
        [
            'SELECT ticket_id, used, uses_left FROM wpt_d_tickets ORDER BY ticket_id',
            [],
            [['ticket_id' => '1', 'used' => '1', 'uses_left' => '2'], ['ticket_id' => '2', 'used' => '6', 'uses_left' => ''], ['ticket_id' => '3', 'used' => '9', 'uses_left' => '0'], ['ticket_id' => '4', 'used' => '1', 'uses_left' => '10']],
        ],
        [
            'DELETE FROM wpt_d_tickets WHERE (uses_left != \'\' AND uses_left = 0) OR (valid_until IS NOT NULL AND valid_until < %s)',
            ['2024-02-01'],
            null,
        ],
        [
            'SELECT COUNT(*) AS n FROM wpt_d_tickets',
            [],
            [['n' => '3']],
        ],
        [
            'SELECT comment_ID FROM wpt_d_comments WHERE comment_approved = 1 ORDER BY comment_ID',
            [],
            [['comment_ID' => '1'], ['comment_ID' => '4']],
        ],
    ],
    'options as counters (WooCommerce install, MonsterInsights)' => [
        [
            'UPDATE wpt_d_options SET option_value = 1 WHERE option_name = \'setup\' AND option_value < 1',
            [],
            null,
        ],
        [
            'UPDATE wpt_d_options SET option_value = option_value + 1 WHERE option_name = %s',
            ['counter'],
            null,
        ],
        [
            'INSERT INTO wpt_d_options (option_name, option_value) VALUES (\'counter\', 1), (\'fresh\', 1) ON DUPLICATE KEY UPDATE option_value = option_value + 1',
            [],
            null,
        ],
        [
            'SELECT option_name, option_value FROM wpt_d_options WHERE option_name <> \'label\' ORDER BY option_name',
            [],
            [['option_name' => 'counter', 'option_value' => '43'], ['option_name' => 'fresh', 'option_value' => '1'], ['option_name' => 'setup', 'option_value' => '1']],
        ],
        [
            'INSERT INTO wpt_d_options (option_name, option_value) VALUES (%s, %d) ON DUPLICATE KEY UPDATE option_value = 5',
            ['counter', 9],
            null,
        ],
        [
            'SELECT option_value FROM wpt_d_options WHERE option_name = \'counter\'',
            [],
            [['option_value' => '5']],
        ],
    ],
    'joins without a condition (WooCommerce order items)' => [
        [
            'SELECT i.item_id, m.meta_key FROM wpt_d_items i INNER JOIN wpt_d_itemmeta m WHERE m.item_id = i.item_id AND i.kind = \'fee\'',
            [],
            [['item_id' => '2', 'meta_key' => 'sum']],
        ],
        [
            'SELECT COUNT(*) AS n FROM wpt_d_items a JOIN wpt_d_items b JOIN wpt_d_items c ON c.item_id = a.item_id',
            [],
            [['n' => '9']],
        ],
        [
            'DELETE m FROM wpt_d_itemmeta AS m INNER JOIN wpt_d_items AS i WHERE m.item_id = i.item_id AND i.basket = %d AND i.kind = %s',
            [1, 'fee'],
            null,
        ],
        [
            'SELECT COUNT(*) AS n FROM wpt_d_itemmeta',
            [],
            [['n' => '6']],
        ],
    ],
    'lookup tables filled from meta (WooCommerce)' => [
        [
            'UPDATE wpt_d_lookup lt INNER JOIN (SELECT lt.item_id, MIN(meta_value + 0) AS low, MAX(meta_value + 0) AS high FROM wpt_d_lookup lt LEFT JOIN wpt_d_postmeta c ON lt.item_id = c.post_id AND c.meta_key = \'_cost\' WHERE c.meta_value <> \'\' GROUP BY lt.item_id) AS source ON source.item_id = lt.item_id SET lt.low = source.low, lt.high = source.high',
            [],
            null,
        ],
        [
            'SELECT item_id, low, high FROM wpt_d_lookup ORDER BY item_id',
            [],
            [['item_id' => '1', 'low' => '12.5000', 'high' => '12.5000'], ['item_id' => '2', 'low' => '8.0000', 'high' => '8.0000'], ['item_id' => '3', 'low' => null, 'high' => null]],
        ],
        [
            'INSERT INTO wpt_d_items (basket, kind) SELECT DISTINCT p.ID, %s FROM wpt_d_posts p LEFT JOIN wpt_d_items i ON i.basket = p.ID WHERE i.item_id IS NULL AND p.post_type = \'gathering\'',
            ['gift'],
            null,
        ],
        [
            'INSERT INTO wpt_d_items (basket, kind) SELECT DISTINCT \'9\', post_type FROM wpt_d_posts WHERE post_type = \'ware\'',
            [],
            null,
        ],
        [
            'SELECT basket, kind FROM wpt_d_items WHERE basket > 2 ORDER BY basket',
            [],
            [['basket' => '5', 'kind' => 'gift'], ['basket' => '9', 'kind' => 'ware']],
        ],
        [
            'SELECT COUNT(meta_id) AS n FROM wpt_d_postmeta WHERE meta_key LIKE %s AND post_id = %d FOR UPDATE',
            ['\\_c%', 1],
            [['n' => '1']],
        ],
    ],
    'rate limits by upsert (WooCommerce)' => [
        [
            'INSERT INTO wpt_d_limits (slot, expires, remaining) VALUES (%s, %d, %d) ON DUPLICATE KEY UPDATE remaining = IF(expires < %d, VALUES(remaining), GREATEST(remaining - 1, 0)), expires = IF(expires < %d, VALUES(expires), expires)',
            ['qr', 100, 3, 50, 50],
            null,
        ],
        [
            'INSERT INTO wpt_d_limits (slot, expires, remaining) VALUES (%s, %d, %d) ON DUPLICATE KEY UPDATE remaining = IF(expires < %d, VALUES(remaining), GREATEST(remaining - 1, 0))',
            ['qr', 200, 3, 60],
            null,
        ],
        [
            'SELECT slot, expires, remaining FROM wpt_d_limits',
            [],
            [['slot' => 'qr', 'expires' => '100', 'remaining' => '2']],
        ],
    ],
    'claimed jobs (Action Scheduler)' => [
        [
            'UPDATE wpt_d_queue SET claim_id = %d, tries = tries + 1 WHERE claim_id = 0 AND state = %s AND due <= %s ORDER BY tries ASC, due ASC, job_id ASC LIMIT %d',
            [7, 'waiting', '2024-03-02 12:00:00', 2],
            null,
        ],
        [
            'SELECT job_id, claim_id, tries FROM wpt_d_queue ORDER BY job_id',
            [],
            [['job_id' => '1', 'claim_id' => '7', 'tries' => '1'], ['job_id' => '2', 'claim_id' => '7', 'tries' => '1'], ['job_id' => '3', 'claim_id' => '0', 'tries' => '0'], ['job_id' => '4', 'claim_id' => '0', 'tries' => '0']],
        ],
        [
            'SELECT job_id FROM wpt_d_queue WHERE state IN (%s, %s) AND claim_id = %d ORDER BY FIELD(state, \'waiting\', \'done\'), due DESC LIMIT 0, 5',
            ['waiting', 'done', 0],
            [['job_id' => '4'], ['job_id' => '3']],
        ],
        [
            'SELECT q.state, COUNT(q.state) AS number FROM wpt_d_queue q GROUP BY q.state HAVING number > 1',
            [],
            [['state' => 'waiting', 'number' => '3']],
        ],
        [
            'INSERT wpt_d_queue (state, due) VALUES (%s, \'2024-03-04 00:00:00\'), (%s, \'2024-03-01 00:00:00\')',
            ['queued', 'queued'],
            null,
        ],
        [
            'UPDATE wpt_d_queue t1 JOIN ( SELECT job_id from wpt_d_queue WHERE claim_id = 0 AND due <= %s AND state=%s ORDER BY tries ASC, due ASC, job_id ASC LIMIT %d FOR UPDATE ) t2 ON t1.job_id = t2.job_id SET claim_id=%d, due=%s',
            ['2024-03-05 00:00:00', 'queued', 1, 8, '2024-03-06 00:00:00'],
            null,
        ],
        [
            'SELECT due, claim_id FROM wpt_d_queue WHERE state = %s ORDER BY due',
            ['queued'],
            [['due' => '2024-03-04 00:00:00', 'claim_id' => '0'], ['due' => '2024-03-06 00:00:00', 'claim_id' => '8']],
        ],
        [
            'INSERT INTO wpt_d_postmeta (post_id, meta_key, meta_value) VALUES (90, \'_schedule\', %s)',
            ["O:1:\"A\":1:{s:4:\"\0A\0b\";s:4:\"it's\";}"],
            null,
        ],
        [
            'SELECT meta_value FROM wpt_d_postmeta WHERE post_id = 90 AND meta_value = %s',
            ["O:1:\"A\":1:{s:4:\"\0A\0b\";s:4:\"it's\";}"],
            [['meta_value' => "O:1:\"A\":1:{s:4:\"\0A\0b\";s:4:\"it's\";}"]],
        ],
        [
            'DELETE FROM wpt_d_postmeta WHERE post_id = 90',
            [],
            null,
        ],
    ],
    'traffic log (Wordfence, WP Statistics)' => [
        [
            'SELECT DATE(FROM_UNIXTIME(atTime)) AS day, COUNT(*) AS hits, SUM(statusCode = 404) AS missing FROM wpt_d_hits GROUP BY day ORDER BY day DESC',
            [],
            [['day' => '2024-03-02', 'hits' => '1', 'missing' => '0'], ['day' => '2024-03-01', 'hits' => '2', 'missing' => '1']],
        ],
        [
            'SELECT !ISNULL(userAgent) AS known FROM wpt_d_hits ORDER BY id',
            [],
            [['known' => '1'], ['known' => '1'], ['known' => '0']],
        ],
        [
            'SELECT id, atTime FROM wpt_d_hits WHERE atTime > %.6f ORDER BY atTime DESC LIMIT %d',
            [1709280001.5, 1],
            [['id' => '3', 'atTime' => '1709366400.250000']],
        ],
        [
            'SELECT FLOOR(atTime / 3600) * 3600 AS slot, COUNT(DISTINCT userAgent) AS agents FROM wpt_d_hits GROUP BY slot ORDER BY slot',
            [],
            [['slot' => '1709280000', 'agents' => '1'], ['slot' => '1709283600', 'agents' => '1'], ['slot' => '1709366400', 'agents' => '0']],
        ],
    ],
    'information_schema (All in One SEO, Ninja Forms, Wordfence)' => [
        [
            'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = \'atTime\'',
            ['wpt_d_hits'],
            [['COLUMN_NAME' => 'atTime']],
        ],
        [
            'SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = \'wpt_d_limits\' ORDER BY ordinal_position',
            [],
            [['COLUMN_NAME' => 'slot_id'], ['COLUMN_NAME' => 'slot'], ['COLUMN_NAME' => 'expires'], ['COLUMN_NAME' => 'remaining']],
        ],
        [
            'SELECT DATA_TYPE AS t, CHARACTER_MAXIMUM_LENGTH AS l, IS_NULLABLE AS n, COLUMN_KEY AS k FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'wpt_d_limits\' AND COLUMN_NAME = \'slot\'',
            [],
            [['t' => 'varchar', 'l' => '50', 'n' => 'NO', 'k' => 'UNI']],
        ],
        [
            'SELECT COUNT(*) AS n FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'wpt_d_posts\' AND INDEX_NAME = \'PRIMARY\'',
            [],
            [['n' => '1']],
        ],
        [
            'SELECT s.INDEX_NAME, s.COLUMN_NAME, s.NON_UNIQUE FROM information_schema.statistics s WHERE s.table_schema = DATABASE() AND s.table_name = \'wpt_d_posts\' AND s.index_name = \'type_status\' ORDER BY s.SEQ_IN_INDEX',
            [],
            [['INDEX_NAME' => 'type_status', 'COLUMN_NAME' => 'post_type', 'NON_UNIQUE' => '1'], ['INDEX_NAME' => 'type_status', 'COLUMN_NAME' => 'post_status', 'NON_UNIQUE' => '1']],
        ],
        [
            'SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE \'wpt\\_d\\_item%%\' ORDER BY name',
            [],
            [['name' => 'wpt_d_itemmeta', 'engine' => 'InnoDB'], ['name' => 'wpt_d_items', 'engine' => 'InnoDB']],
        ],
        [
            'SELECT table_name AS \'name\', round(((data_length + index_length) / 1024 / 1024), 0) * 0 \'size\' FROM information_schema.TABLES WHERE table_schema = DATABASE() AND table_name = \'wpt_d_hits\'',
            [],
            [['name' => 'wpt_d_hits', 'size' => '0']],
        ],
        [
            // WP_Site_Health, without the estimated numbers
            'SELECT TABLE_NAME AS \'table\', TABLE_ROWS * 0 AS \'rows\', SUM(data_length + index_length) * 0 AS \'bytes\' FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (\'wpt_d_hits\',\'wpt_d_posts\') GROUP BY TABLE_NAME ORDER BY TABLE_NAME',
            [],
            [['table' => 'wpt_d_hits', 'rows' => '0', 'bytes' => '0'], ['table' => 'wpt_d_posts', 'rows' => '0', 'bytes' => '0']],
        ],
        [
            'SELECT COUNT(*) AS n FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = \'wpt_d_limits\' AND referenced_table_name IS NULL',
            [],
            [['n' => '2']],
        ],
        [
            'SHOW TRIGGERS LIKE \'wpt_d_%%\'',
            [],
            [],
        ],
    ],
    'locks (The Events Calendar, MainWP, Duplicator)' => [
        [
            'SELECT GET_LOCK(SHA1(%s), %d) AS l',
            ['import', 1],
            [['l' => '1']],
        ],
        [
            'SELECT IS_USED_LOCK(SHA1(%s)) = CONNECTION_ID() AS mine',
            ['import'],
            [['mine' => '1']],
        ],
        [
            'SELECT IS_USED_LOCK(\'other\') AS holder',
            [],
            [['holder' => null]],
        ],
        [
            'SELECT RELEASE_LOCK(SHA1(%s)) AS l',
            ['import'],
            [['l' => '1']],
        ],
    ],
    'every nth row (sitemaps of Yoast SEO, All in One SEO, Rank Math)' => [
        [
            'SELECT %i FROM (SELECT @n:=0) start JOIN %i USE INDEX (%i) WHERE %i IN (%s, %s) AND %i = %s AND (@n:=@n+1) %% %d = 0 ORDER BY %i ASC',
            ['post_date', 'wpt_d_posts', 'type_status', 'post_status', 'publish', 'inherit', 'post_type', 'ware', 2, 'ID'],
            [['post_date' => '2024-03-05 10:00:00']],
        ],
        [
            'SELECT MAX(changed) AS changed, COUNT(*) AS total FROM (SELECT @line := @line + 1 AS number, GREATEST(x.post_date, x.post_date) AS changed FROM (SELECT * FROM wpt_d_posts WHERE post_status = \'publish\' ORDER BY post_date ASC LIMIT 9999) AS x CROSS JOIN (SELECT @line := 0) AS vars) AS y GROUP BY CEIL(number / 3) ORDER BY CEIL(number / 3)',
            [],
            [['changed' => '2024-03-02 11:00:00', 'total' => '3'], ['changed' => '2024-03-05 10:00:00', 'total' => '1']],
        ],
        [
            'SELECT ID FROM (SELECT @line := @line + 1 AS number, ID, post_date FROM (SELECT p.ID, p.post_date FROM wpt_d_posts p WHERE p.post_parent = 0 ORDER BY p.post_date DESC) AS x CROSS JOIN (SELECT @line := 0) AS vars ORDER BY post_date DESC) AS y WHERE number = 1 OR number %% %d = 1',
            [2],
            [['ID' => '2'], ['ID' => '5']],
        ],
        [
            'SELECT post_date FROM (SELECT @c:=@c c, wpt_d_posts.post_date FROM (SELECT @c:=0) r, wpt_d_posts WHERE post_type = %s ORDER BY post_date ASC) x WHERE c %% %d = 0 ORDER BY post_date DESC',
            ['ware', 2],
            [['post_date' => '2024-03-05 10:00:00'], ['post_date' => '2024-03-01 09:00:00']],
        ],
    ],
    'totals of a subquery (WooCommerce statistics)' => [
        [
            'SELECT way, SUM(total) AS sums, COUNT(basket) AS n FROM (SELECT i.basket, IFNULL(MAX(CASE WHEN m.meta_key = \'via\' THEN m.meta_value END), \'\') way, MAX(CASE WHEN m.meta_key = \'sum\' THEN m.meta_value END) total FROM wpt_d_items i LEFT JOIN wpt_d_itemmeta m ON m.item_id = i.item_id WHERE i.kind = \'line\' GROUP BY i.basket) AS baskets GROUP BY way',
            [],
            [['way' => '', 'sums' => '33', 'n' => '2']],
        ],
    ],
    'listings (Polylang, TablePress, Jetpack)' => [
        [
            'SELECT DISTINCT post_type FROM wpt_d_posts WHERE post_status NOT IN (\'trash\', \'auto-draft\') ORDER BY post_type',
            [],
            [['post_type' => 'attachment'], ['post_type' => 'gathering'], ['post_type' => 'ware'], ['post_type' => 'ware_kind']],
        ],
        [
            'SELECT p.ID, GROUP_CONCAT(m.meta_key ORDER BY m.meta_key SEPARATOR \',\') AS names FROM wpt_d_posts p LEFT JOIN wpt_d_postmeta m ON m.post_id = p.ID WHERE p.post_type LIKE \'ware%%\' GROUP BY p.ID ORDER BY p.menu_order',
            [],
            [['ID' => '3', 'names' => '_cost,_seen'], ['ID' => '2', 'names' => '_cost,_image,_left'], ['ID' => '1', 'names' => '_cost,_image,_left,_seen']],
        ],
        [
            'SELECT COALESCE(SUM(OCTET_LENGTH(option_name) + OCTET_LENGTH(OCTET_LENGTH(option_name))), 0) + 1 AS bytes FROM wpt_d_options WHERE option_name = \'label\'',
            [],
            [['bytes' => '7']],
        ],
        [
            'SELECT COALESCE(MAX(ID), 0) AS last FROM wpt_d_posts WHERE post_type = \'none\'',
            [],
            [['last' => '0']],
        ],
        [
            '(SELECT ID, post_title FROM wpt_d_posts WHERE post_type = \'ware\' LIMIT 1) UNION ALL (SELECT comment_ID, comment_approved FROM wpt_d_comments WHERE comment_ID = 2)',
            [],
            [['ID' => '1', 'post_title' => 'Mug'], ['ID' => '2', 'post_title' => 'spam']],
        ],
        [
            'SELECT SQL_CALC_FOUND_ROWS p.ID FROM wpt_d_posts p WHERE 1=1 AND (((p.post_title LIKE \'%%mug%%\') OR (p.post_type LIKE \'%%mug%%\'))) ORDER BY p.post_title LIKE \'%%mug%%\' DESC, p.post_date DESC LIMIT 0, 10',
            [],
            [['ID' => '3'], ['ID' => '1']],
        ],
    ],
    'a column joined under two spellings (Akismet)' => [
        [
            'SELECT n.note_id, n.comment_id FROM wpt_d_commentnotes AS n LEFT JOIN wpt_d_comments AS c USING(comment_id) WHERE c.comment_id IS NULL AND n.note_id > %d ORDER BY n.note_id LIMIT 50',
            [0],
            [['note_id' => '3', 'comment_id' => '77']],
        ],
        [
            'SELECT n.comment_id FROM wpt_d_commentnotes n INNER JOIN wpt_d_comments c USING (comment_id) WHERE n.note = \'sent\' AND c.comment_approved = %s ORDER BY n.comment_id',
            ['1'],
            [['comment_id' => '1'], ['comment_id' => '4']],
        ],
    ],
    'an alias that is also a column (WooCommerce related products)' => [
        [
            'SELECT w.ID AS id, w.post_parent AS parent_id FROM wpt_d_posts AS w INNER JOIN wpt_d_lookup AS l ON w.ID = l.item_id LEFT JOIN (SELECT post_id FROM wpt_d_postmeta WHERE meta_key = %s) AS hidden ON hidden.post_id = id WHERE w.post_type IN (\'ware\', \'ware_kind\') AND hidden.post_id IS NULL ORDER BY id',
            ['_left'],
            [['id' => '3', 'parent_id' => '1']],
        ],
    ],
    'keys that start with an underscore (WordPress, Yoast SEO)' => [
        [
            'SELECT DISTINCT meta_key FROM wpt_d_itemmeta WHERE meta_key NOT BETWEEN \'_\' AND \'_z\' HAVING meta_key NOT LIKE %s ORDER BY meta_key LIMIT 30',
            ['\\_%'],
            [['meta_key' => 'number'], ['meta_key' => 'sum'], ['meta_key' => 'ware']],
        ],
        [
            'SELECT COUNT(*) AS n FROM wpt_d_postmeta WHERE meta_key BETWEEN \'_\' AND \'_z\'',
            [],
            [['n' => '12']],
        ],
    ],
    'names that PostgreSQL reserves (Tutor LMS, Paid Memberships Pro)' => [
        [
            'SELECT user.ID, user.post_title FROM wpt_d_posts AS user INNER JOIN wpt_d_items do ON do.basket = user.ID WHERE user.post_title LIKE %s GROUP BY user.ID ORDER BY user.ID',
            ['%a%'],
            [['ID' => '2', 'post_title' => 'Plate'], ['ID' => '5', 'post_title' => 'Fair']],
        ],
        [
            'SELECT COUNT(DISTINCT user.ID) AS total FROM wpt_d_posts user LEFT JOIN wpt_d_postmeta AS end ON end.post_id = user.ID AND end.meta_key = \'_cost\' WHERE (user.post_type = \'ware\' OR user.post_title = %s)',
            ['Fair'],
            [['total' => '3']],
        ],
        [
            'SELECT user FROM (SELECT holder AS user FROM wpt_d_plans) AS holders WHERE user = %d',
            [1],
            [['user' => '1']],
        ],
    ],
    'results read by the text of their column (LearnPress, Tutor LMS)' => [
        [
            'SELECT COUNT(*) FROM wpt_d_plans',
            [],
            [['COUNT(*)' => '3']],
        ],
        [
            'SELECT holder, MAX(plan_id), COUNT( DISTINCT starts ) FROM wpt_d_plans GROUP BY holder ORDER BY holder',
            [],
            [['holder' => '1', 'MAX(plan_id)' => '1', 'COUNT( DISTINCT starts )' => '1'], ['holder' => '2', 'MAX(plan_id)' => '3', 'COUNT( DISTINCT starts )' => '2']],
        ],
        [
            'SELECT DISTINCT(holder) FROM wpt_d_plans ORDER BY holder',
            [],
            [['holder' => '1'], ['holder' => '2']],
        ],
        [
            'SELECT plan_id, \'members\', 1 FROM wpt_d_plans WHERE plan_id = 1',
            [],
            [['plan_id' => '1', 'members' => 'members', 1 => '1']],
        ],
    ],
    'time zones (Paid Memberships Pro)' => [
        [
            'SELECT CONVERT_TZ(starts, \'+00:00\', \'+09:00\') AS t FROM wpt_d_plans ORDER BY plan_id',
            [],
            [['t' => '2024-03-01 09:30:00'], ['t' => '2024-07-01 21:00:00'], ['t' => '2025-01-01 03:00:00']],
        ],
        [
            'SELECT DATE_FORMAT(CONVERT_TZ(starts, \'+00:00\', %s), \'%%k\') AS hour FROM wpt_d_plans ORDER BY plan_id',
            ['-05:30'],
            [['hour' => '19'], ['hour' => '6'], ['hour' => '12']],
        ],
        [
            'SELECT UNIX_TIMESTAMP(CONVERT_TZ(starts, \'+00:00\', @@global.time_zone)) AS t FROM wpt_d_plans WHERE plan_id = 2',
            [],
            [['t' => '1719835200']],
        ],
    ],
    'amounts kept as text (Paid Memberships Pro)' => [
        [
            'SELECT SUM(price) AS total FROM wpt_d_plans',
            [],
            [['total' => '20.5']],
        ],
        [
            'SELECT holder, AVG(price) AS average FROM wpt_d_plans GROUP BY holder HAVING SUM(price) > 0 ORDER BY holder',
            [],
            [['holder' => '1', 'average' => '12.5'], ['holder' => '2', 'average' => '4']],
        ],
    ],
    'IDs kept as text (Smash Balloon Instagram Feed)' => [
        [
            'SELECT plan_id FROM wpt_d_plans WHERE code_id IN (1, 12) ORDER BY plan_id',
            [],
            [['plan_id' => '1'], ['plan_id' => '2']],
        ],
        [
            'SELECT plan_id FROM wpt_d_plans WHERE code_id = 12',
            [],
            [['plan_id' => '2']],
        ],
        [
            'SELECT media_id FROM wpt_d_feed_posts WHERE feed_id = 12',
            [],
            [['media_id' => 'b2']],
        ],
        [
            'SELECT record_id FROM wpt_d_feed_posts WHERE feed_id IN (1, 12) ORDER BY record_id',
            [],
            [['record_id' => '1'], ['record_id' => '2']],
        ],
    ],
    'distinct pairs (Smash Balloon Instagram Feed)' => [
        [
            'SELECT COUNT(DISTINCT holder, coupon) AS n FROM wpt_d_plans',
            [],
            [['n' => '2']],
        ],
        [
            'SELECT COUNT(DISTINCT holder, starts) AS n FROM wpt_d_plans WHERE starts >= DATE_SUB(%s, INTERVAL 1 YEAR)',
            ['2025-01-15'],
            [['n' => '3']],
        ],
    ],
    'one row of each group (Tutor LMS, WPvivid)' => [
        [
            'SELECT * FROM wpt_d_plans WHERE coupon = \'x\' GROUP BY holder ORDER BY holder',
            [],
            [['plan_id' => '1', 'holder' => '1', 'price' => '12.50', 'starts' => '2024-03-01 00:30:00', 'note' => 'img/a.png', 'place' => '5', 'coupon' => 'x', 'code_id' => '1'], ['plan_id' => '2', 'holder' => '2', 'price' => '8', 'starts' => '2024-07-01 12:00:00', 'note' => 'img/b.png', 'place' => '3', 'coupon' => 'x', 'code_id' => '12']],
        ],
        [
            'SELECT COUNT(i.item_id) AS items, i.basket AS owner, p.* FROM wpt_d_items i INNER JOIN wpt_d_plans p ON p.plan_id = i.basket AND p.holder = %d GROUP BY owner ORDER BY items DESC',
            [1],
            [['items' => '2', 'owner' => '1', 'plan_id' => '1', 'holder' => '1', 'price' => '12.50', 'starts' => '2024-03-01 00:30:00', 'note' => 'img/a.png', 'place' => '5', 'coupon' => 'x', 'code_id' => '1']],
        ],
        [
            'SELECT p.*, COUNT(plan_id) AS n, SUM(place) AS places FROM wpt_d_plans p WHERE holder = 1',
            [],
            [['plan_id' => '1', 'holder' => '1', 'price' => '12.50', 'starts' => '2024-03-01 00:30:00', 'note' => 'img/a.png', 'place' => '5', 'coupon' => 'x', 'code_id' => '1', 'n' => '1', 'places' => '5']],
        ],
    ],
    'columns left out of INSERT (Smash Balloon Instagram Feed, GiveWP)' => [
        [
            'INSERT INTO wpt_d_plans (holder, price) VALUES (%d, %s), (4, \'1\')',
            [3, '5.25'],
            null,
        ],
        [
            'INSERT INTO wpt_d_plans (holder, price, coupon) SELECT holder, CONCAT(price, \'0\'), \'copy\' FROM wpt_d_plans WHERE plan_id = %d',
            [1],
            null,
        ],
        [
            'INSERT INTO wpt_d_plans SET holder = 5',
            [],
            null,
        ],
        [
            'SELECT holder, price, starts, note, place, coupon FROM wpt_d_plans WHERE plan_id > 3 ORDER BY plan_id',
            [],
            [['holder' => '3', 'price' => '5.25', 'starts' => '0000-00-00 00:00:00', 'note' => '', 'place' => '2', 'coupon' => null], ['holder' => '4', 'price' => '1', 'starts' => '0000-00-00 00:00:00', 'note' => '', 'place' => '2', 'coupon' => null], ['holder' => '1', 'price' => '12.500', 'starts' => '0000-00-00 00:00:00', 'note' => '', 'place' => '2', 'coupon' => 'copy'], ['holder' => '5', 'price' => '', 'starts' => '0000-00-00 00:00:00', 'note' => '', 'place' => '2', 'coupon' => null]],
        ],
    ],
    'expired options (WP-Optimize, ProfilePress, The Events Calendar)' => [
        [
            'INSERT INTO wpt_d_options (option_name, option_value) VALUES (\'_timeout_old\', \'1700000000\'), (\'_old\', \'x\'), (\'_timeout_new\', \'9999999999\'), (\'_new\', \'y\'), (\'slots\', \'12|b\')',
            [],
            null,
        ],
        [
            'SELECT a.option_name FROM wpt_d_options a LEFT JOIN wpt_d_options b ON b.option_name = CONCAT(\'_timeout\', a.option_name) WHERE a.option_name NOT LIKE \'\\_timeout%%\' AND b.option_value < UNIX_TIMESTAMP()',
            [],
            [['option_name' => '_old']],
        ],
        [
            'SELECT COUNT(*) AS n FROM wpt_d_options WHERE option_name LIKE \'\\_timeout%%\' AND %d < option_value',
            [1800000000],
            [['n' => '1']],
        ],
        [
            'SELECT option_name FROM wpt_d_options WHERE option_name LIKE %s AND option_value < (UNIX_TIMESTAMP() - 3600)',
            ['\\_timeout%'],
            [['option_name' => '_timeout_old']],
        ],
        [
            'UPDATE wpt_d_options SET option_value = %s WHERE option_name = \'slots\' AND SUBSTRING_INDEX(option_value, \'|\', 1) + 0 < %d',
            ['13|c', 13],
            null,
        ],
        [
            'SELECT option_value FROM wpt_d_options WHERE option_name = \'slots\'',
            [],
            [['option_value' => '13|c']],
        ],
    ],
    'counters in JSON (Forminator)' => [
        [
            'INSERT INTO wpt_d_options (option_name, option_value) VALUES (\'usage\', \'{"since": 100, "events": 4}\')',
            [],
            null,
        ],
        [
            'SELECT COALESCE(JSON_EXTRACT(option_value, \'$.events\'), 0) AS events, COALESCE(JSON_EXTRACT(option_value, \'$.none\'), 0) AS none FROM wpt_d_options WHERE option_name = %s',
            ['usage'],
            [['events' => '4', 'none' => '0']],
        ],
        [
            'UPDATE wpt_d_options SET option_value = CASE WHEN COALESCE(JSON_EXTRACT(option_value, \'$.since\'), 0) + %d < %d THEN JSON_SET(option_value, \'$.since\', %d, \'$.events\', 0) ELSE JSON_SET(option_value, \'$.events\', COALESCE(JSON_EXTRACT(option_value, \'$.events\'), 0) + 1) END WHERE option_name = \'usage\'',
            [50, 200, 200],
            null,
        ],
        [
            'UPDATE wpt_d_options SET option_value = CASE WHEN COALESCE(JSON_EXTRACT(option_value, \'$.since\'), 0) + %d < %d THEN JSON_SET(option_value, \'$.since\', %d, \'$.events\', 0) ELSE JSON_SET(option_value, \'$.events\', COALESCE(JSON_EXTRACT(option_value, \'$.events\'), 0) + 1) END WHERE option_name = \'usage\'',
            [50, 210, 210],
            null,
        ],
        [
            'SELECT JSON_EXTRACT(option_value, \'$.since\') AS since, JSON_EXTRACT(option_value, \'$.events\') AS events FROM wpt_d_options WHERE option_name = \'usage\'',
            [],
            [['since' => '200', 'events' => '1.0']],
        ],
    ],
    'values in JSON (Action Scheduler)' => [
        [
            'INSERT INTO wpt_d_options (option_name, option_value) VALUES (\'args\', \'{"n": 2, "color": "red"}\')',
            [],
            null,
        ],
        [
            'SELECT option_name FROM wpt_d_options a WHERE option_name=%s AND JSON_EXTRACT(a.option_value, %s)=%d AND JSON_EXTRACT(a.option_value, %s)=%s',
            ['args', '$.n', 2, '$.color', 'red'],
            [['option_name' => 'args']],
        ],
        [
            'SELECT option_name FROM wpt_d_options a WHERE option_name=%s AND (JSON_EXTRACT(a.option_value, %s)=%d OR JSON_EXTRACT(a.option_value, %s)=%s)',
            ['args', '$.n', 3, '$.color', 'blue'],
            [],
        ],
        [
            'DELETE FROM wpt_d_options WHERE option_name = %s',
            ['args'],
            null,
        ],
    ],
    'paths and positions (Photo Gallery)' => [
        [
            'UPDATE wpt_d_plans SET note = INSERT(note, LOCATE(%s, note), CHAR_LENGTH(%s), %s) WHERE plan_id < 4',
            ['img/b', 'img/b', 'pictures/z'],
            null,
        ],
        [
            'SET @i := 0',
            [],
            null,
        ],
        [
            'UPDATE wpt_d_plans SET `place` = (@i := @i + 1) WHERE plan_id < %d ORDER BY `place` ASC',
            [4],
            null,
        ],
        [
            'SELECT note, place FROM wpt_d_plans WHERE plan_id < 4 ORDER BY plan_id',
            [],
            [['note' => 'img/a.png', 'place' => '3'], ['note' => 'pictures/z.png', 'place' => '1'], ['note' => 'img/c.png', 'place' => '2']],
        ],
    ],
    'pages found by a hash (Ultimate Member)' => [
        [
            'SELECT ID FROM wpt_d_posts WHERE SUBSTRING(MD5(ID), 1, 6) = %s AND post_status = \'publish\'',
            ['c81e72'],
            [['ID' => '2']],
        ],
        [
            'SELECT post_id FROM wpt_d_postmeta WHERE meta_key = \'_left\' AND meta_value LIKE 7',
            [],
            [['post_id' => '1']],
        ],
    ],
    'more of information_schema (WPvivid, MainWP, NextGEN Gallery, TranslatePress, WooPayments)' => [
        [
            'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = \'FOREIGN KEY\' AND TABLE_NAME = %s LIMIT 1',
            ['wpt_d_plans'],
            [],
        ],
        [
            'SELECT CONSTRAINT_TYPE AS type FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'wpt_d_limits\' ORDER BY type',
            [],
            [['type' => 'PRIMARY KEY'], ['type' => 'UNIQUE']],
        ],
        [
            'SELECT COUNT(*) AS n FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = \'wpt_d_plans\'',
            [],
            [['n' => '0']],
        ],
        [
            'SELECT COUNT(*) AS parts, MAX(COALESCE(SUB_PART, 0)) AS prefix FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = \'wpt_d_plans\' AND index_name = \'note\'',
            [],
            [['parts' => '1', 'prefix' => '20']],
        ],
        [
            'SELECT COLUMN_NAME, CHARACTER_OCTET_LENGTH, CHARACTER_SET_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'wpt_d_plans\' AND COLUMN_NAME IN (\'price\', \'coupon\') ORDER BY COLUMN_NAME',
            [],
            [['COLUMN_NAME' => 'coupon', 'CHARACTER_OCTET_LENGTH' => '80', 'CHARACTER_SET_NAME' => 'utf8mb4'], ['COLUMN_NAME' => 'price', 'CHARACTER_OCTET_LENGTH' => '64', 'CHARACTER_SET_NAME' => 'utf8mb4']],
        ],
        [
            'SELECT VIEW_DEFINITION FROM INFORMATION_SCHEMA.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
            ['wpt_d_plans'],
            [],
        ],
        [
            'SELECT SUPPORT FROM INFORMATION_SCHEMA.ENGINES WHERE ENGINE = \'InnoDB\'',
            [],
            [['SUPPORT' => 'DEFAULT']],
        ],
        [
            'SELECT DISTINCT PRIVILEGE_TYPE FROM information_schema.user_privileges WHERE PRIVILEGE_TYPE IN (\'INDEX\', \'DROP\') ORDER BY PRIVILEGE_TYPE',
            [],
            [['PRIVILEGE_TYPE' => 'DROP'], ['PRIVILEGE_TYPE' => 'INDEX']],
        ],
    ],
    'HAVING and GROUP BY within subqueries (WP ERP, Facebook for WooCommerce, Download Monitor)' => [
        [
            'SELECT SUM(total) AS amount FROM (SELECT holder, SUM(place) AS total FROM wpt_d_plans GROUP BY holder HAVING total > 3) AS sums',
            [],
            [['amount' => '5']],
        ],
        [
            'SELECT COUNT(post_id) AS n FROM (SELECT post_id, COUNT(meta_key) entries FROM wpt_d_postmeta GROUP BY post_id HAVING entries > 2) AS many',
            [],
            [['n' => '3']],
        ],
        [
            'SELECT SUM(meta_value) AS s FROM (SELECT post_id, meta_value, meta_key FROM wpt_d_postmeta WHERE meta_key = %s GROUP BY post_id) AS m LEFT JOIN wpt_d_posts ON m.post_id = wpt_d_posts.ID WHERE post_status = \'publish\'',
            ['_cost'],
            [['s' => '20.5']],
        ],
    ],
    'a subquery for each group (Dokan, WP ERP)' => [
        [
            'SELECT i.basket, COUNT(*) AS n, (SELECT COUNT(*) FROM wpt_d_itemmeta m WHERE m.item_id = i.item_id) AS metas FROM wpt_d_items i WHERE i.basket = %d GROUP BY i.basket',
            [2],
            [['basket' => '2', 'n' => '1', 'metas' => '3']],
        ],
    ],
    'GROUP BY a column that an alias also names (Formidable)' => [
        [
            'SELECT p.holder AS basket, COUNT(*) AS n FROM wpt_d_items i JOIN wpt_d_plans p ON p.plan_id = i.basket GROUP BY basket ORDER BY basket',
            [],
            [['basket' => '1', 'n' => '2'], ['basket' => '2', 'n' => '1'], ['basket' => '4', 'n' => '1']],
        ],
    ],
    'arithmetic on text (WP-PostRatings, LifterLMS, WP Travel Engine)' => [
        [
            'SELECT SUM((meta_value+0.00)) AS total FROM wpt_d_postmeta WHERE meta_key = \'_cost\'',
            [],
            [['total' => '20.5']],
        ],
        [
            'SELECT SUM(a.meta_value - COALESCE(b.meta_value, 0)) AS net FROM wpt_d_postmeta a LEFT JOIN wpt_d_postmeta b ON b.post_id = a.post_id AND b.meta_key = \'_image\' WHERE a.meta_key = \'_cost\'',
            [],
            [['net' => '16.5']],
        ],
        [
            'SELECT a.post_id, (a.meta_value + b.meta_value) AS together FROM wpt_d_postmeta a JOIN wpt_d_postmeta b ON b.post_id = a.post_id AND b.meta_key = \'_left\' WHERE a.meta_key = \'_cost\' ORDER BY a.post_id',
            [],
            [['post_id' => '1', 'together' => '19.5'], ['post_id' => '2', 'together' => null]],
        ],
        [
            'SELECT SUM(CASE WHEN COALESCE(NULLIF(meta_value, \'\'), 0) + 0 <= 0 THEN 1 ELSE 0 END) AS unpriced FROM wpt_d_postmeta WHERE meta_key = \'_cost\'',
            [],
            [['unpriced' => '1']],
        ],
        [
            'SELECT SUM(IF(meta_key = %s, meta_value, 0)) AS cost FROM wpt_d_postmeta WHERE post_id = %d',
            ['_cost', 1],
            [['cost' => '12.5']],
        ],
    ],
    'text compared with the time (Event Tickets, Defender)' => [
        [
            'SELECT post_id FROM wpt_d_postmeta WHERE meta_key = \'_starts\' AND meta_value < NOW()',
            [],
            [['post_id' => '5']],
        ],
        [
            'SELECT COUNT(*) AS n FROM wpt_d_postmeta WHERE meta_key = \'_seen\' AND meta_value < UNIX_TIMESTAMP(NOW() - INTERVAL 1 DAY)',
            [],
            [['n' => '2']],
        ],
    ],
    'functions of JSON (Advanced Database Cleaner, FiboSearch, CartFlows)' => [
        [
            'SELECT option_name FROM wpt_d_options WHERE JSON_VALID(option_value) AND option_name IN (\'counter\', \'label\', \'setup\') ORDER BY option_name',
            [],
            [['option_name' => 'counter'], ['option_name' => 'setup']],
        ],
        [
            'SELECT JSON_CONTAINS(\'[3,5,8]\', \'5\') AS has, JSON_CONTAINS(\'{"tags":[1,2]}\', \'7\', \'$.tags\') AS hasnt',
            [],
            [['has' => '1', 'hasnt' => '0']],
        ],
        [
            'SELECT JSON_OBJECTAGG(meta_key, meta_value) AS costs FROM wpt_d_postmeta WHERE post_id = 1 AND meta_key IN (\'_cost\', \'_left\')',
            [],
            [['costs' => '{"_cost": "12.50", "_left": "7"}']],
        ],
    ],
    'conditions as numbers (WP Recipe Maker, FooGallery)' => [
        [
            'SELECT MAX(p.ID IS NOT NULL) AS linked, MIN(post_type = %s) AS all_ware FROM wpt_d_posts p',
            ['ware'],
            [['linked' => '1', 'all_ware' => '0']],
        ],
        [
            'SELECT meta_key, CASE WHEN meta_key = \'_cost\' THEN LEFT(meta_value, 2) ELSE (LENGTH(meta_value) > 0) END AS evidence FROM wpt_d_postmeta WHERE post_id = 1 ORDER BY meta_id',
            [],
            [['meta_key' => '_cost', 'evidence' => '12'], ['meta_key' => '_image', 'evidence' => '1'], ['meta_key' => '_left', 'evidence' => '1'], ['meta_key' => '_seen', 'evidence' => '1']],
        ],
    ],
    'rows with their total (Defender)' => [
        [
            'SELECT IFNULL(post_type, \'all\') AS type, COUNT(*) AS n FROM wpt_d_posts GROUP BY post_type WITH ROLLUP',
            [],
            [['type' => 'attachment', 'n' => '1'], ['type' => 'gathering', 'n' => '1'], ['type' => 'ware', 'n' => '2'], ['type' => 'ware_kind', 'n' => '1'], ['type' => 'all', 'n' => '5']],
        ],
    ],
    'names that are keywords (Dokan, WP ERP, Statify, Product Feed PRO)' => [
        [
            'SELECT `order`.basket FROM wpt_d_items AS `order` WHERE order.item_id = 2',
            [],
            [['basket' => '1']],
        ],
        [
            'SELECT start, end FROM wpt_d_events ORDER BY start',
            [],
            [['start' => '2024-01-01 09:00:00', 'end' => '2024-01-01 10:00:00'], ['start' => '2024-02-01 09:00:00', 'end' => '2024-02-01 12:00:00'], ['start' => '2025-03-01 09:00:00', 'end' => '2025-03-02 09:00:00']],
        ],
        [
            'SELECT DISTINCT YEAR(`start`) AS `year` FROM wpt_d_events ORDER BY `year` DESC',
            [],
            [['year' => '2025'], ['year' => '2024']],
        ],
        [
            'SELECT m.meta_key FROM wpt_d_postmeta AS m, wpt_d_posts AS posts WHERE m.post_id = posts.id AND posts.id = %d ORDER BY m.meta_id',
            [5],
            [['meta_key' => '_starts'], ['meta_key' => '_lasts'], ['meta_key' => '_ends']],
        ],
    ],
    'a column in capitals named without (Download Monitor)' => [
        [
            'SELECT id FROM wpt_d_events WHERE code = \'cd\'',
            [],
            [['id' => '2']],
        ],
    ],
    'CHAR without its spaces (LifterLMS)' => [
        [
            'SELECT code, CONCAT(code, \'|\') AS shown FROM wpt_d_events ORDER BY ID',
            [],
            [['code' => 'ab', 'shown' => 'ab|'], ['code' => 'cd', 'shown' => 'cd|'], ['code' => 'ef', 'shown' => 'ef|']],
        ],
    ],
    'an empty text compared with a number (wpDataTables)' => [
        [
            'SELECT ID FROM wpt_d_events WHERE flag = \'\' OR flag IS NULL ORDER BY ID',
            [],
            [['ID' => '1'], ['ID' => '3']],
        ],
    ],
    'values of different types to choose from (Download Manager)' => [
        [
            'SELECT COUNT(DISTINCT COALESCE(NULLIF(used, 0), uses_left)) AS visitors FROM wpt_d_tickets',
            [],
            [['visitors' => '2']],
        ],
    ],
    'text functions and a list of IDs (WP Travel Engine)' => [
        [
            'SELECT COUNT(*) AS n FROM wpt_d_postmeta WHERE meta_key = \'_image\' AND SUBSTRING_INDEX(meta_value, \':\', 1) IN (SELECT ID FROM wpt_d_posts)',
            [],
            [['n' => '1']],
        ],
    ],
    'columns of a subquery of meta values (LifterLMS, Cart Abandonment Recovery)' => [
        [
            'SELECT p.ID, rev.total FROM wpt_d_posts p JOIN (SELECT m.meta_value AS owner, COUNT(*) AS total FROM wpt_d_postmeta m WHERE m.meta_key = \'_image\' GROUP BY m.meta_value) AS rev ON rev.owner = p.ID ORDER BY p.ID',
            [],
            [['ID' => '4', 'total' => '1']],
        ],
        [
            'SELECT post_id FROM (SELECT post_id, MAX(CASE WHEN meta_key = \'_left\' THEN meta_value END) AS left_over FROM wpt_d_postmeta GROUP BY post_id) AS l WHERE left_over <= 7 ORDER BY post_id',
            [],
            [['post_id' => '1']],
        ],
    ],
    'expressions named as written (Breeze, myCRED)' => [
        [
            'SELECT COUNT(*) + 1, MAX(place) * 2 FROM wpt_d_plans',
            [],
            [['COUNT(*) + 1' => '8', 'MAX(place) * 2' => '6']],
        ],
    ],
    'server status and collations (Contextual Related Posts, Real Cookie Banner)' => [
        [
            'SHOW GLOBAL STATUS WHERE Variable_name = \'Innodb_have_none\'',
            [],
            [],
        ],
        [
            'SELECT ccsa.CHARACTER_SET_NAME AS charset FROM information_schema.COLLATION_CHARACTER_SET_APPLICABILITY ccsa WHERE ccsa.COLLATION_NAME = \'utf8mb4_unicode_ci\'',
            [],
            [['charset' => 'utf8mb4']],
        ],
    ],
    'a sequence kept by LAST_INSERT_ID() (Slimstat, Forminator)' => [
        [
            'UPDATE wpt_d_options SET option_value = LAST_INSERT_ID(option_value + 1) WHERE option_name = \'counter\'',
            [],
            null,
        ],
        [
            'SELECT LAST_INSERT_ID() AS next',
            [],
            [['next' => '6']],
        ],
        [
            'SELECT option_value FROM wpt_d_options WHERE option_name = \'counter\'',
            [],
            [['option_value' => '6']],
        ],
    ],
    'a variable that counts rows after another column (SEOPress)' => [
        [
            'SELECT ID FROM (SELECT p.ID, @pos := @pos + 1 AS pos FROM wpt_d_posts p LEFT JOIN wpt_d_postmeta m ON m.post_id = p.ID AND m.meta_key = \'_image\' CROSS JOIN (SELECT @pos := 0) AS seed WHERE p.post_status = %s AND (m.meta_value IS NULL OR m.meta_value <> \'\') ORDER BY p.ID DESC) AS ranked WHERE (pos - 1) %% %d = 0',
            ['publish', 2],
            [['ID' => '5'], ['ID' => '1']],
        ],
    ],
    'a variable that collects the descendants of a row (wpDiscuz)' => [
        [
            'SELECT `kids`.`ID`, `kids`.`post_title` FROM (SELECT ID, post_title, post_parent FROM wpt_d_posts WHERE post_type <> \'revision\') `kids`, (SELECT @under := %d) AS `seed` WHERE FIND_IN_SET(`kids`.`post_parent`, @under) AND LENGTH(@under := CONCAT(@under, \',\', `kids`.`ID`)) ORDER BY `kids`.`ID`',
            [1],
            [['ID' => '3', 'post_title' => 'Blue mug'], ['ID' => '4', 'post_title' => 'Picture']],
        ],
    ],
    'a subquery that selects text, or a date (LifterLMS)' => [
        [
            'SELECT p.ID, COALESCE((SELECT m.meta_value FROM wpt_d_postmeta m WHERE m.post_id = p.ID AND m.meta_key = \'_starts\' ORDER BY m.meta_id DESC LIMIT 1), p.post_date) AS since FROM wpt_d_posts p WHERE COALESCE((SELECT m.meta_value FROM wpt_d_postmeta m WHERE m.post_id = p.ID AND m.meta_key = \'_starts\' ORDER BY m.meta_id DESC LIMIT 1), p.post_date) < %s ORDER BY p.ID',
            ['2024-03-02 12:00:00'],
            [['ID' => '1', 'since' => '2024-03-01 09:00:00'], ['ID' => '3', 'since' => '2024-03-02 11:00:00']],
        ],
    ],
    'numbers and conditions as the results of CASE' => [
        [
            'SELECT SUM(CASE WHEN post_type = %s THEN 10 ELSE post_status = %s END) AS score FROM wpt_d_posts',
            ['ware', 'inherit'],
            [['score' => '21']],
        ],
    ],
    'WITH ROLLUP of an alias' => [
        [
            'SELECT YEAR(post_date) AS y, COUNT(*) AS n FROM wpt_d_posts GROUP BY y WITH ROLLUP',
            [],
            [['y' => '2024', 'n' => '5'], ['y' => null, 'n' => '5']],
        ],
    ],
    'dates of ACF and ISO dates compared with the day' => [
        [
            'SELECT d.meta_value FROM (SELECT \'20240501\' AS meta_value UNION ALL SELECT \'20990501\' UNION ALL SELECT \'2099-01-01T08:00\' UNION ALL SELECT \'soon\') d WHERE d.meta_value >= CURDATE() ORDER BY d.meta_value',
            [],
            [['meta_value' => '2099-01-01T08:00'], ['meta_value' => '20990501']],
        ],
    ],
    'JSON_REMOVE (Hummingbird)' => [
        [
            'SELECT JSON_REMOVE(%s, \'$.queue[0]\', \'$.owner\') AS rest',
            ['{"queue": ["a", "b"], "owner": 7, "since": 1}'],
            [['rest' => '{"queue": ["b"], "since": 1}']],
        ],
    ],
    'tables in parentheses (Hummingbird)' => [
        [
            'SELECT drafts, notes, drafts + notes AS total FROM ((SELECT COUNT(*) AS drafts FROM wpt_d_posts WHERE post_status <> \'publish\') AS p, (SELECT COUNT(*) AS notes FROM wpt_d_comments) AS c)',
            [],
            [['drafts' => '1', 'notes' => '4', 'total' => '5']],
        ],
    ],
    'an ID in lowercase compared with meta values (Featured Image from URL)' => [
        [
            'SELECT meta_id FROM wpt_d_postmeta WHERE meta_key = %s AND NOT EXISTS (SELECT 1 FROM wpt_d_posts p WHERE p.id = meta_value) ORDER BY meta_id',
            ['_image'],
            [['meta_id' => '5']],
        ],
    ],
    'FOR UPDATE with a LEFT JOIN (Featured Image from URL)' => [
        [
            'SELECT p.ID, m.meta_value FROM wpt_d_posts p LEFT JOIN wpt_d_postmeta m ON m.post_id = p.ID AND m.meta_key = \'_left\' WHERE p.ID IN (%d, %d) ORDER BY p.ID FOR UPDATE',
            [1, 2],
            [['ID' => '1', 'meta_value' => '7'], ['ID' => '2', 'meta_value' => null]],
        ],
    ],
    'the processes of the database (Backup Migration)' => [
        [
            'SELECT COUNT(*) AS n FROM information_schema.PROCESSLIST WHERE ID = CONNECTION_ID()',
            [],
            [['n' => '1']],
        ],
    ],
    'NULLIF into a time (Easy MCP AI)' => [
        [
            'INSERT INTO wpt_d_queue (state, due) VALUES (%s, NULLIF(%s, \'\')), (%s, NULLIF(%s, \'\'))',
            ['open', '', 'later', '2030-01-01 08:00:00'],
            null,
        ],
        [
            'SELECT state, due FROM wpt_d_queue WHERE state IN (\'open\', \'later\') ORDER BY state',
            [],
            [['state' => 'later', 'due' => '2030-01-01 08:00:00'], ['state' => 'open', 'due' => null]],
        ],
    ],
    'a counter started on its own, ordered by FIELD (Enhanced Media Library)' => [
        [
            'SELECT @spot := 0',
            [],
            [['@spot := 0' => '0']],
        ],
        [
            'UPDATE wpt_d_posts SET wpt_d_posts.menu_order = ( @spot := @spot + 1 ) WHERE wpt_d_posts.ID IN (%d, %d, %d) AND post_type <> %s ORDER BY FIELD(wpt_d_posts.ID, %d, %d, %d)',
            [1, 2, 3, 'revision', 3, 1, 2],
            null,
        ],
        [
            'SELECT ID, menu_order FROM wpt_d_posts WHERE ID IN (1, 2, 3) ORDER BY ID',
            [],
            [['ID' => '1', 'menu_order' => '2'], ['ID' => '2', 'menu_order' => '3'], ['ID' => '3', 'menu_order' => '1']],
        ],
    ],
];
