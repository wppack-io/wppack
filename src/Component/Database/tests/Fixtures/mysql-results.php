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

// What MySQL 8.4 returns, without ONLY_FULL_GROUP_BY as WordPress sets it:
// the query, the arguments of prepare() and the rows.
return [
    'tables' => [
        'p' => 'ID bigint unsigned NOT NULL AUTO_INCREMENT, author bigint unsigned NOT NULL DEFAULT 0, title varchar(100) NOT NULL DEFAULT \'\', body longtext, posted datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\', status varchar(20) NOT NULL DEFAULT \'publish\', n int DEFAULT NULL, PRIMARY KEY (ID)',
        'm' => 'meta_id bigint unsigned NOT NULL AUTO_INCREMENT, post_id bigint unsigned NOT NULL DEFAULT 0, meta_key varchar(191) DEFAULT NULL, meta_value longtext, PRIMARY KEY (meta_id)',
    ],
    'rows' => [
        'INSERT INTO wpt_d_p (author, title, body, posted, status, n) VALUES (1, \'Hello World\', \'foo bar\', \'2024-01-31 10:20:30\', \'publish\', 3), (1, \'Apple\', \'it\\\'s "quoted"\', \'2024-02-29 00:00:00\', \'draft\', 2), (2, \'Banana\', \'a\\nb\', \'2023-12-31 23:59:59\', \'publish\', 0), (2, \'Cherry\', \'100% a_b c:\\\\dir\', \'2024-03-01 05:06:07\', \'publish\', NULL)',
        'INSERT INTO wpt_d_m (post_id, meta_key, meta_value) VALUES (1, \'price\', \'10\'), (2, \'price\', \'9.5\'), (3, \'price\', \'abc\'), (4, \'price\', \'\'), (1, \'when\', \'2024-05-01 10:00:00\'), (2, \'when\', \'not a date\'), (3, \'when\', \'2023-01-01\')',
    ],
    'archives' => [
        [
            'SELECT YEAR(posted) AS `year`, MONTH(posted) AS `month`, count(ID) AS posts FROM wpt_d_p WHERE status = \'publish\' GROUP BY YEAR(posted), MONTH(posted) ORDER BY posted DESC',
            [],
            [['2024', '3', '1'], ['2024', '1', '1'], ['2023', '12', '1']],
        ],
        [
            'SELECT DISTINCT WEEK(`posted`, 1) AS `week`, YEAR(`posted`) AS `yr`, DATE_FORMAT(`posted`, \'%%Y-%%m-%%d\') AS `yyyymmdd`, count(`ID`) AS `posts` FROM `wpt_d_p` GROUP BY WEEK(`posted`, 1), YEAR(`posted`) ORDER BY `posted` DESC',
            [],
            [['9', '2024', '2024-02-29', '2'], ['5', '2024', '2024-01-31', '1'], ['52', '2023', '2023-12-31', '1']],
        ],
        [
            'SELECT DISTINCT YEAR(posted) AS year FROM wpt_d_p WHERE status <> %s ORDER BY posted DESC',
            ['x'],
            [['2024'], ['2023']],
        ],
    ],
    'meta queries' => [
        [
            'SELECT p.ID FROM wpt_d_p p INNER JOIN wpt_d_m m ON p.ID = m.post_id WHERE 1=1 AND (m.meta_key = \'price\') GROUP BY p.ID ORDER BY m.meta_value+0 DESC, p.ID LIMIT 0, 10',
            [],
            [['1'], ['2'], ['3'], ['4']],
        ],
        [
            'SELECT p.ID FROM wpt_d_p p INNER JOIN wpt_d_m m ON p.ID = m.post_id WHERE m.meta_key = %s GROUP BY p.ID ORDER BY m.meta_value ASC',
            ['price'],
            [['4'], ['1'], ['2'], ['3']],
        ],
        [
            'SELECT post_id FROM wpt_d_m WHERE meta_key = %s AND CAST(meta_value AS DECIMAL(10,2)) >= %s ORDER BY post_id',
            ['price', '9.50'],
            [['1'], ['2']],
        ],
        [
            'SELECT post_id FROM wpt_d_m WHERE meta_key = %s AND CAST(meta_value AS DATETIME) > %s ORDER BY post_id',
            ['when', '2023-06-01 00:00:00'],
            [['1']],
        ],
        [
            'SELECT post_id FROM wpt_d_m WHERE meta_key = \'price\' AND meta_value > 9 ORDER BY post_id',
            [],
            [['1'], ['2']],
        ],
        [
            'SELECT SUM(meta_value) AS s FROM wpt_d_m WHERE meta_key = \'price\'',
            [],
            [['19.5']],
        ],
        [
            'SELECT COUNT(NULLIF(`meta_value` LIKE \'%%a%%\', false)) AS c, COUNT(*) AS t FROM wpt_d_m',
            [],
            [['2', '7']],
        ],
    ],
    'date queries' => [
        [
            'SELECT ID FROM wpt_d_p WHERE DATE_FORMAT(posted, %s) >= %f ORDER BY ID',
            ['%H.%i', 9.3],
            [['1'], ['3']],
        ],
        [
            'SELECT ID FROM wpt_d_p WHERE DATE_FORMAT(posted, %s) = %f ORDER BY ID',
            ['%H.%i%s', 5.0607],
            [['4']],
        ],
        [
            'SELECT ID FROM wpt_d_p WHERE HOUR(posted) = 10 AND DAYOFWEEK(posted) = 4 AND WEEKDAY(posted) + 1 = 3 AND WEEK(posted, 1) = 5',
            [],
            [['1']],
        ],
        [
            'SELECT ID FROM wpt_d_p WHERE posted > DATE_SUB(%s, INTERVAL %d DAY) ORDER BY ID',
            ['2024-03-01 00:00:00', 40],
            [['1'], ['2'], ['4']],
        ],
        [
            'SELECT ID FROM wpt_d_p WHERE posted BETWEEN %s AND %s + INTERVAL 1 DAY ORDER BY ID',
            ['2024-01-01', '2024-02-28'],
            [['1'], ['2']],
        ],
        [
            'SELECT ID FROM wpt_d_p WHERE posted LIKE \'2024-0%%\' ORDER BY ID',
            [],
            [['1'], ['2'], ['4']],
        ],
    ],
    'dates' => [
        [
            'SELECT DATE_ADD(\'2024-01-31\', INTERVAL 1 MONTH) AS a, DATE_SUB(posted, INTERVAL -1 HOUR) AS b, posted + INTERVAL \'1:30\' HOUR_MINUTE AS c, DATE(posted) AS d, TIME(posted) AS e, SECOND(posted) AS f FROM wpt_d_p ORDER BY ID',
            [],
            [['2024-02-29', '2024-01-31 11:20:30', '2024-01-31 11:50:30', '2024-01-31', '10:20:30', '30'], ['2024-02-29', '2024-02-29 01:00:00', '2024-02-29 01:30:00', '2024-02-29', '00:00:00', '0'], ['2024-02-29', '2024-01-01 00:59:59', '2024-01-01 01:29:59', '2023-12-31', '23:59:59', '59'], ['2024-02-29', '2024-03-01 06:06:07', '2024-03-01 06:36:07', '2024-03-01', '05:06:07', '7']],
        ],
        [
            'SELECT DATE_FORMAT(posted, \'%%W %%a %%w %%j %%u %%U %%v %%x\') AS a, DATE_FORMAT(posted, \'%%l:%%i %%p, %%M %%e %%D %%b\') AS b, DATE_FORMAT(posted, \'Day %%d, 100%%%%\') AS c FROM wpt_d_p ORDER BY ID',
            [],
            [['Wednesday Wed 3 031 05 04 05 2024', '10:20 AM, January 31 31st Jan', 'Day 31, 100%'], ['Thursday Thu 4 060 09 08 09 2024', '12:00 AM, February 29 29th Feb', 'Day 29, 100%'], ['Sunday Sun 0 365 52 53 52 2023', '11:59 PM, December 31 31st Dec', 'Day 31, 100%'], ['Friday Fri 5 061 09 08 09 2024', '5:06 AM, March 1 1st Mar', 'Day 01, 100%']],
        ],
        [
            'SELECT WEEK(posted) AS w0, WEEK(posted, 1) AS w1, WEEK(posted, 3) AS w3, WEEK(posted, 4) AS w4, WEEK(posted, 5) AS w5, YEARWEEK(posted) AS y0, YEARWEEK(posted, 1) AS y1 FROM wpt_d_p ORDER BY ID',
            [],
            [['4', '5', '5', '5', '5', '202404', '202405'], ['8', '9', '9', '9', '9', '202408', '202409'], ['53', '52', '52', '53', '52', '202353', '202352'], ['8', '9', '9', '9', '9', '202408', '202409']],
        ],
        [
            'SELECT DATEDIFF(\'2024-03-01 00:00:00\', \'2024-02-28 23:59:59\') AS a, TIMESTAMPDIFF(MONTH, \'2024-01-31\', \'2024-03-01\') AS b, TIMESTAMPDIFF(HOUR, posted, \'2024-01-01\') AS c, UNIX_TIMESTAMP(\'2024-01-01\') AS d, FROM_UNIXTIME(1704067200, \'%%Y-%%m\') AS e, LENGTH(NOW()) AS f FROM wpt_d_p ORDER BY ID',
            [],
            [['2', '1', '-730', '1704067200', '2024-01', '19'], ['2', '1', '-1416', '1704067200', '2024-01', '19'], ['2', '1', '0', '1704067200', '2024-01', '19'], ['2', '1', '-1445', '1704067200', '2024-01', '19']],
        ],
        [
            'SELECT YEAR(%s) AS y, LAST_DAY(%s) AS l, DATE_FORMAT(%s, \'%%M %%Y\') AS m',
            ['2024-02-03', '2024-02-03', '2024-02-03'],
            [['2024', '2024-02-29', 'February 2024']],
        ],
    ],
    'groups' => [
        [
            'SELECT author, SUM(n) AS total FROM wpt_d_p GROUP BY author HAVING total > %d ORDER BY total DESC',
            [1],
            [['1', '5']],
        ],
        [
            'SELECT ID, n * 2 AS dbl FROM wpt_d_p WHERE author = %d HAVING dbl > %d ORDER BY dbl DESC',
            [1, 3],
            [['1', '6'], ['2', '4']],
        ],
        [
            'SELECT SUM(status = \'publish\') AS a, COUNT(IF(n > 1, 1, NULL)) AS b, GROUP_CONCAT(DISTINCT status ORDER BY status SEPARATOR \'; \') AS c, GROUP_CONCAT(ID, \':\', title ORDER BY ID DESC) AS d FROM wpt_d_p',
            [],
            [['3', '2', 'draft; publish', '4:Cherry,3:Banana,2:Apple,1:Hello World']],
        ],
        [
            'SELECT DISTINCT author FROM wpt_d_p ORDER BY posted',
            [],
            [['2'], ['1']],
        ],
        [
            'SELECT ID, ROW_NUMBER() OVER (ORDER BY posted) AS r FROM wpt_d_p ORDER BY ID',
            [],
            [['1', '2'], ['2', '3'], ['3', '1'], ['4', '4']],
        ],
    ],
    'conditions' => [
        [
            'SELECT ID FROM wpt_d_p WHERE n AND 1 ORDER BY ID',
            [],
            [['1'], ['2']],
        ],
        [
            'SELECT ID FROM wpt_d_p WHERE ID BETWEEN 1 AND 3 AND NOT n ORDER BY ID',
            [],
            [['3']],
        ],
        [
            'SELECT ID FROM wpt_d_p WHERE FIND_IN_SET(ID, %s) && (n = 2 || n IS NULL) ORDER BY ID',
            ['1,2,4'],
            [['2'], ['4']],
        ],
        [
            'SELECT ID FROM wpt_d_p WHERE n <=> NULL',
            [],
            [['4']],
        ],
        [
            'SELECT IF(n, \'y\', \'n\') AS a, CASE WHEN n THEN 1 ELSE 0 END AS b, n IS NULL AS c, n = 2 AS d FROM wpt_d_p ORDER BY ID',
            [],
            [['y', '1', '0', '0'], ['y', '1', '0', '1'], ['n', '0', '0', '0'], ['n', '0', '1', null]],
        ],
        [
            'SELECT ID FROM wpt_d_p WHERE ID LIKE \'%%1%%\'',
            [],
            [['1']],
        ],
        [
            'SELECT ID FROM wpt_d_p ORDER BY title LIKE \'%%an%%\' DESC, FIELD(ID, 4, 2) DESC, ID',
            [],
            [['3'], ['2'], ['4'], ['1']],
        ],
        [
            "SELECT ID /* it's ? */ FROM wpt_d_p WHERE title = %s # don't\n",
            ['Apple'],
            [['2']],
        ],
    ],
    'strings' => [
        [
            'SELECT CONCAT(title, n) AS a, LENGTH(title) AS b, LEFT(posted, 7) AS c, SUBSTRING(title, -3, 2) AS d, SUBSTRING_INDEX(\'a.b.c\', \'.\', 2) AS e, SUBSTRING_INDEX(\'a.b.c\', \'.\', -2) AS f, LOCATE(\'a\', title, 3) AS g FROM wpt_d_p ORDER BY ID',
            [],
            [['Hello World3', '11', '2024-01', 'rl', 'a.b', 'b.c', '0'], ['Apple2', '5', '2024-02', 'pl', 'a.b', 'b.c', '0'], ['Banana0', '6', '2023-12', 'an', 'a.b', 'b.c', '4'], [null, '6', '2024-03', 'rr', 'a.b', 'b.c', '0']],
        ],
        [
            'SELECT \'it\\\'s\' AS a, \'a\\nb\' AS b, \'a\\\\b\' AS c, \'x\'\'y\' AS d, LENGTH(\'日本\') AS e, CHAR_LENGTH(\'日本\') AS f',
            [],
            [['it\'s', "a\nb", 'a\\b', 'x\'y', '6', '2']],
        ],
        [
            'SELECT body FROM wpt_d_p ORDER BY ID',
            [],
            [['foo bar'], ['it\'s "quoted"'], ["a\nb"], ['100% a_b c:\\dir']],
        ],
        [
            'SELECT ID FROM wpt_d_p WHERE body LIKE \'%%\\\\_%%\' OR body LIKE %s',
            ['%c:\\\\\\\\dir'],
            [['4']],
        ],
        [
            'SELECT SHA2(\'a\', 256) AS a, HEX(\'abc\') AS b, TO_BASE64(\'abc\') AS c, STRCMP(\'a\', \'b\') AS d, FORMAT(1234567.891, 2) AS e, ELT(2, \'a\', \'b\') AS f',
            [],
            [['ca978112ca1bbdcafac231b39a23dc4da786eff8147c4e72b9807785afee48bb', '616263', 'YWJj', '-1', '1,234,567.89', 'b']],
        ],
    ],
    'numbers' => [
        [
            'SELECT n / 2 AS a, 7 DIV 2 AS b, 7 MOD 4 AS c, n / (n - 2) AS d, TRUNCATE(2.789, 1) AS e, LOG2(8) AS f, GREATEST(n, 1) AS g FROM wpt_d_p ORDER BY ID',
            [],
            [['1.5000', '3', '3', '3.0000', '2.7', '3', '3'], ['1.0000', '3', '3', null, '2.7', '3', '2'], ['0.0000', '3', '3', '0.0000', '2.7', '3', '1'], [null, '3', '3', null, '2.7', '3', null]],
        ],
        [
            'SELECT ID FROM wpt_d_p ORDER BY ID LIMIT 2, 18446744073709551615',
            [],
            [['3'], ['4']],
        ],
    ],
];
