<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Concrete Factory Method creator that produces AdminAccountProduct instances.
 */

namespace App\Patterns\FactoryMethod\UserProvisioning;

use App\Contracts\Users\RoleAccountProductInterface;
use App\Patterns\FactoryMethod\UserProvisioning\Products\AdminAccountProduct;

class AdminAccountCreator extends AbstractUserAccountCreator
{
    public function __construct(
        private readonly AdminAccountProduct $product = new AdminAccountProduct(),
    ) {
    }

    protected function createAccountProduct(): RoleAccountProductInterface
    {
        return $this->product;
    }
}
