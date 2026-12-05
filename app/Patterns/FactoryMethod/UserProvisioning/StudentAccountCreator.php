<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Concrete Factory Method creator that produces StudentAccountProduct instances.
 */

namespace App\Patterns\FactoryMethod\UserProvisioning;

use App\Contracts\Users\RoleAccountProductInterface;
use App\Patterns\FactoryMethod\UserProvisioning\Products\StudentAccountProduct;

class StudentAccountCreator extends AbstractUserAccountCreator
{
    public function __construct(
        private readonly StudentAccountProduct $product = new StudentAccountProduct(),
    ) {
    }

    protected function createAccountProduct(): RoleAccountProductInterface
    {
        return $this->product;
    }
}
