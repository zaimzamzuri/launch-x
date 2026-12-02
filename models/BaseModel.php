<?php

class BaseModel
{
    protected static $table;

    public static function find($id)
    {
        $stmt = db()->prepare(
            "SELECT * FROM " . static::$table . " WHERE id=?"
        );

        $stmt->execute([$id]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public static function where($column, $operator, $value)
    {
        $stmt = db()->prepare(
            "SELECT * FROM " . static::$table . " WHERE $column $operator ?"
        );

        $stmt->execute([$value]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function create($data)
    {
        $columns = implode(',', array_keys($data));

        $placeholders = implode(',', array_fill(0, count($data), '?'));

        $stmt = db()->prepare(
            "INSERT INTO " . static::$table . " ($columns) VALUES ($placeholders)"
        );

        $stmt->execute(array_values($data));

        return db()->lastInsertId();
    }
    public static function all()
    {
        $stmt = db()->prepare("SELECT * FROM " . static::$table);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
