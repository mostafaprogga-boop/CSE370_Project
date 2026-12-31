<?php
// Support databases created with the original leading space in the admin column.
function admin_birth_column(mysqli $conn): string
{
    $columns = $conn->query('SHOW COLUMNS FROM `Admin`');
    $names = array_column($columns->fetch_all(MYSQLI_ASSOC), 'Field');
    return in_array('Data_of_Birth', $names, true) ? 'Data_of_Birth' : ' Data_of_Birth';
}

function valid_adult_birth_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $today = new DateTimeImmutable('today');
    return $date && $date->format('Y-m-d') === $value && $date <= $today->modify('-18 years');
}
