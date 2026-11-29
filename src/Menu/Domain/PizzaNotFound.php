<?php
namespace App\Menu\Domain;

final class PizzaNotFound extends PizzaRejected
{
    public function __construct()
    {
        parent::__construct('Cette pizza n’existe plus.');
    }
}
