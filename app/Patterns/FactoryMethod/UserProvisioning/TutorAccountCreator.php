<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Concrete Factory Method creator that produces TutorAccountProduct instances.
 */

namespace App\Patterns\FactoryMethod\UserProvisioning;

use App\Contracts\Users\RoleAccountProductInterface;
use App\Patterns\FactoryMethod\UserProvisioning\Products\TutorAccountProduct;

class TutorAccountCreator extends AbstractUserAccountCreator
{
    public function __construct(
        private readonly TutorAccountProduct $product = new TutorAccountProduct(),
    ) {
    }

    protected function createAccountProduct(): RoleAccountProductInterface
    {
        return $this->product;
    }
}
