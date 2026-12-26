<?php
// #2532: the Done when's name, support-allow-list-test (move 22452): it runs test_support_allow_list.php with the same arguments and exit code.
//   MYSQL_TEST_DSN=… php support-allow-list-test.php <site root copy>/app
require __DIR__ . '/test_support_allow_list.php';
