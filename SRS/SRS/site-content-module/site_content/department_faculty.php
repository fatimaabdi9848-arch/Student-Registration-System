<?php

function department_read_faculties(mysqli $connection, bool $lockRows = false): array
{
    $sql = 'SELECT content_id, content_key, content_value FROM site_content ORDER BY content_id' . ($lockRows ? ' FOR UPDATE' : '');
    $statement = $connection->prepare($sql);
    $statement->execute();
    $statement->bind_result($contentId, $contentKey, $contentValue);
    $faculties = [];
    while ($statement->fetch()) {
        $key = (string) $contentKey;
        if (!str_starts_with($key, 'faculty_')) continue;
        $data = json_decode((string) $contentValue, true);
        if (!is_array($data) || !is_string($data['name'] ?? null) || !is_array($data['departments'] ?? null)) {
            $statement->close();
            throw new RuntimeException('A faculty definition is not valid JSON.');
        }
        $departmentNames = [];
        foreach ($data['departments'] as $name) {
            if (is_string($name) && trim($name) !== '') $departmentNames[] = trim($name);
        }
        $faculties[$key] = ['id' => (int) $contentId, 'key' => $key, 'data' => $data, 'departments' => $departmentNames, 'name' => trim($data['name'])];
    }
    $statement->close();
    return $faculties;
}

function department_association_map(array $faculties): array
{
    $map = [];
    foreach ($faculties as $key => $faculty) {
        foreach ($faculty['departments'] as $name) {
            $map[$name]['keys'][] = $key;
            $map[$name]['names'][] = $faculty['name'];
        }
    }
    foreach ($map as &$association) {
        $association['keys'] = array_values(array_unique($association['keys']));
        $association['names'] = array_values(array_unique($association['names']));
    }
    unset($association);
    return $map;
}

function department_save_faculty_associations(mysqli $connection, array $faculties, ?string $oldName, ?string $newName, ?string $newFacultyKey): void
{
    if ($newName !== null && ($newFacultyKey === null || !isset($faculties[$newFacultyKey]))) {
        throw new RuntimeException('Select a valid faculty.');
    }
    $namesToRemove = array_values(array_filter([$oldName, $newName], static fn ($name): bool => is_string($name) && trim($name) !== ''));
    $normalized = array_map(static fn (string $name): string => mb_strtolower(trim($name)), $namesToRemove);
    foreach ($faculties as $key => $faculty) {
        $updatedNames = [];
        foreach ($faculty['departments'] as $departmentName) {
            if (in_array(mb_strtolower(trim($departmentName)), $normalized, true)) continue;
            $updatedNames[] = $departmentName;
        }
        if ($newName !== null && $key === $newFacultyKey) $updatedNames[] = $newName;
        if ($updatedNames === $faculty['departments']) continue;
        $data = $faculty['data'];
        $data['departments'] = array_values($updatedNames);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $update = $connection->prepare('UPDATE site_content SET content_value = ? WHERE content_key = ?');
        $update->bind_param('ss', $json, $key);
        $update->execute();
        $update->close();
    }
}

