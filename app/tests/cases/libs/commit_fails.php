<?php
/**
 * A data source that cannot commit, and does the rest as usual. A test model
 * returns it from getDataSource().
 */
class CommitFailsDataSource
{
    public function __construct(private object $real)
    {
    }

    public function commit($model)
    {
        return false;
    }

    public function __call($method, $args)
    {
        return $this->real->$method(...$args);
    }
}
