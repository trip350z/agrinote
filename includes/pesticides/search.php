<?php
declare(strict_types=1);

const PAGE_SIZE = 40;


function parameter(string $name): string
{
    $value = $_GET[$name] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        throw new InvalidArgumentException('Invalid parameter');
    }
    return $value;
}

function normalize(string $value): string
{
    $value = mb_convert_case(Normalizer::normalize($value, Normalizer::FORM_KC), MB_CASE_FOLD, 'UTF-8');
    return preg_replace_callback('/[ァ-ヶ]/u',
        static fn(array $m): string => IntlChar::chr(IntlChar::ord($m[0]) - 96), $value);
}

function registrationNumber(string $value): ?int
{
    $value = trim(normalize($value));
    if ($value === '') {
        return null;
    }
    if (!preg_match('/\A[0-9]{1,10}\z/', $value) || (int) $value < 1 || (int) $value > 2147483647) {
        throw new InvalidArgumentException('Invalid registration number');
    }
    return (int) $value;
}

function query(PDO $db, string $sql, array $values = []): PDOStatement
{
    $stmt = $db->prepare($sql);
    foreach ($values as $i => $value) {
        $stmt->bindValue($i + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    return $stmt;
}

function fieldLabels(PDO $db, string $table): array
{
    $labels = query($db, 'SELECT field_labels FROM agris_metadata WHERE table_name = ?', [$table])->fetchColumn();
    if ($labels === false) {
        throw new RuntimeException('Agris database metadata is missing');
    }
    $fields = json_decode($labels, true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($fields) || !array_is_list($fields) || count($fields) < 2 || count($fields) > 100) {
        throw new RuntimeException('Invalid Agris database metadata');
    }
    return $fields;
}

function readRows(PDO $db, string $table, string $suffix, array $values): array
{
    $labels = fieldLabels($db, $table);
    $columns = ['registration_id'];
    for ($i = 1; $i < count($labels); $i++) {
        $columns[] = 'f' . $i;
    }
    $stmt = query($db, sprintf($suffix, implode(', ', $columns)), $values);
    $results = [];
    while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
        $row[0] = (int) $row[0];
        $results[] = array_combine($labels, $row);
    }
    return $results;
}

function search(PDO $db): array
{
    $filters = [];
    $values = [];
    foreach (['name' => 'search_name', 'target' => 'search_target'] as $field => $column) {
        $input = normalize(mb_substr(parameter($field), 0, 200, 'UTF-8'));
        foreach (preg_split('/\s+/u', $input, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $length = mb_strlen($term, 'UTF-8');
            $filters[] = "POSITION(CAST(? AS VARCHAR($length) CHARACTER SET UTF8) IN $column) > 0";
            $values[] = $term;
        }
    }
    $usage = parameter('usage');
    if ($usage !== '') {
        $categories = ['除草剤' => '除草', '殺虫剤' => '殺虫', '殺菌剤' => '殺菌'];
        if (!isset($categories[$usage])) {
            throw new InvalidArgumentException('Invalid usage');
        }
        // Application field F1 is 用途. Compound labels can belong to more than one category.
        $filters[] = 'POSITION(CAST(? AS VARCHAR(2) CHARACTER SET UTF8) IN f1) > 0';
        $values[] = $categories[$usage];
    }
    $number = registrationNumber(parameter('number'));
    if ($number !== null) {
        $filters[] = 'registration_id = ?';
        $values[] = $number;
    }
    $page = parameter('page');
    if ($page !== '' && !preg_match('/\A[0-9]{1,10}\z/', $page)) {
        throw new InvalidArgumentException('Invalid page');
    }
    $where = $filters ? ' WHERE ' . implode(' AND ', $filters) : '';
    $scope = 'WITH candidates AS (SELECT * FROM application' . $where . ') ';
    $input = normalize(mb_substr(parameter('crop'), 0, 200, 'UTF-8'));
    $crops = array_unique(preg_split('/\s*[,、]\s*/u', trim($input), -1, PREG_SPLIT_NO_EMPTY));
    $multiple = count($crops) > 1;
    $groups = [];
    $cropValues = [];
    foreach ($crops as $crop) {
        if ($multiple) {
            $length = mb_strlen($crop, 'UTF-8');
            $groups[] = "search_crop = CAST(? AS VARCHAR($length) CHARACTER SET UTF8)";
            $cropValues[] = $crop;
            continue;
        }
        $conditions = [];
        foreach (preg_split('/\s+/u', $crop, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $length = mb_strlen($term, 'UTF-8');
            $conditions[] = "POSITION(CAST(? AS VARCHAR($length) CHARACTER SET UTF8) IN search_crop) > 0";
            $cropValues[] = $term;
        }
        if ($conditions) {
            $groups[] = '(' . implode(' AND ', $conditions) . ')';
        }
    }
    $from = ' FROM candidates app';
    if ($groups) {
        $from .= ' WHERE (' . implode(' OR ', $groups) . ')';
        array_push($values, ...$cropValues);
        if ($multiple) {
            foreach ($groups as $group) {
                $from .= ' AND EXISTS (SELECT 1 FROM candidates matched'
                    . ' WHERE matched.registration_id = app.registration_id AND ' . $group . ')';
            }
            array_push($values, ...$cropValues);
        }
    }
    $total = (int) query($db, $scope . 'SELECT COUNT(*)' . $from, $values)->fetchColumn();
    $pages = max(1, intdiv($total + PAGE_SIZE - 1, PAGE_SIZE));
    $page = min($pages, max(1, (int) $page));
    $skip = ($page - 1) * PAGE_SIZE;
    $rows = readRows($db, 'application',
        $scope . 'SELECT FIRST ' . PAGE_SIZE . " SKIP $skip %s" . $from . ' ORDER BY registration_id, id', $values);
    return ['total' => $total, 'page' => $page, 'pages' => $pages, 'rows' => $rows];
}

