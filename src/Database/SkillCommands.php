<?php

declare(strict_types=1);

namespace App\Database;

use App\Model\Skill;
use App\Pagination\Pager;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class SkillCommands
{
    public function __construct(private Connections $connections, private AuthSessions $sessions) {}

    public function all(): array
    {
        return array_map(Skill::fromDatabase(...), $this->connections->get()->fetchAllAssociative('SELECT * FROM braindump.list_skills(?)', [$this->sessions->token()]));
    }

    public function paginated(int $page): Pager
    {
        $all = $this->all();
        return new Pager(array_slice($all, ($page - 1) * 20, 20), count($all), $page, 20);
    }

    public function get(string $id): Skill
    {
        try { return Skill::fromDatabase($this->connections->get()->fetchAssociative('SELECT * FROM braindump.get_skill(?, ?)', [$this->sessions->token(), $id])); }
        catch (DriverException $e) {
            if (in_array($e->getSQLState(), ['P0002', '22P02'], true)) { throw new NotFoundHttpException('Skill not found.', $e); }
            throw $e;
        }
    }

    public function save(string $id, string $name, string $instructions, bool $create): void
    {
        $sql = $create ? 'SELECT braindump.create_skill(?, ?, ?, ?)' : 'SELECT braindump.update_skill(?, ?, ?, ?)';
        $this->connections->get()->executeQuery($sql, [$this->sessions->token(), $id, $name, $instructions]);
    }

    public function delete(string $id): void
    {
        $this->connections->get()->executeQuery('SELECT braindump.delete_skill(?, ?)', [$this->sessions->token(), $id]);
    }
}
