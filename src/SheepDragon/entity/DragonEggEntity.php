<?php
declare(strict_types=1);

namespace SheepDragon\entity;

use pocketmine\entity\EntitySizeInfo;
use pocketmine\entity\Living;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;

final class DragonEggEntity extends Living{

    public static function getNetworkTypeId() : string{
        return "minecraft:ender_dragon";
    }

    protected function getInitialSizeInfo() : EntitySizeInfo{
        return new EntitySizeInfo(3.0, 3.0);
    }

    public function getName() : string{
        return "DragonEgg";
    }

    public function getPickedItem() : ?Item{
        return VanillaItems::DRAGON_EGG();
    }
}
