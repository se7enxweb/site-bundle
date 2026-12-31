<?php
// creates a user in the Platform the way every caller does, and looks afterwards what is stored
declare(strict_types=1);
use Ibexa\Contracts\Core\Repository\Repository;
$root = getcwd(); require $root . '/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv($root . '/.env');
$kernel = new App\Kernel('dev', false); $kernel->boot(); $c = $kernel->getContainer();
$r = $c->get('ezpublish.api.repository'); $db = $c->get('doctrine')->getConnection();
$login = $argv[1]; $enabled = ($argv[2] ?? '1') === '1';
try {
    $id = $r->sudo(function (Repository $r) use ($login, $enabled) {
        $u = $r->getUserService(); $s = $u->newUserCreateStruct($login, $login . '@example.com', 'Aa1!' . bin2hex(random_bytes(8)), 'eng-GB');
        $s->enabled = $enabled; $s->setField('first_name', 'A'); $s->setField('last_name', 'B');
        $g = $u->loadUserGroupsOfUser($u->loadUserByLogin('admin'));
        return $u->createUser($s, is_array($g) ? $g : iterator_to_array($g))->id;
    });
    echo "create $login: no error, id $id\n";
} catch (Throwable $e) { echo "create $login: ", $e::class, ': ', substr($e->getMessage(), 0, 200), "\n"; }
$row = $db->fetchAssociative('SELECT u.contentobject_id AS id, s.is_enabled, o.status, o.current_version FROM ibexa_user u LEFT JOIN ibexa_user_setting s ON s.user_id = u.contentobject_id LEFT JOIN ibexa_content o ON o.id = u.contentobject_id WHERE u.login = ?', [$login]);
echo "stored: ", json_encode($row), "\n";
if ($row) { echo 'nodes: ', $db->fetchOne('SELECT COUNT(*) FROM ibexa_content_tree WHERE contentobject_id = ?', [$row['id']]), "\n"; }
