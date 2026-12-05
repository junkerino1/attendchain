<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Concrete Factory Method creator that produces ParentAccountProduct instances.
 */

namespace App\Patterns\FactoryMethod\UserProvisioning;

use App\Contracts\Users\RoleAccountProductInterface;
use App\Patterns\FactoryMethod\UserProvisioning\Products\ParentAccountProduct;

class ParentAccountCreator extends AbstractUserAccountCreator
{
    public function __construct(
        private readonly ParentAccountProduct $product = new ParentAccountProduct(),
    ) {
    }

    protected function createAccountProduct(): RoleAccountProductInterface
    {
        return $this->product;
    }
}
