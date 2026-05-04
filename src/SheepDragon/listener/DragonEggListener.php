<?php
declare(strict_types=1);

namespace SheepDragon\listener;

use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\Listener;
use pocketmine\player\Player;
use SheepDragon\manager\DragonEggManager;

final class DragonEggListener implements Listener{

    public function __construct(private DragonEggManager $manager){}

    public function onDamage(EntityDamageByEntityEvent $event) : void{
        $damager = $event->getDamager();
        if(!$damager instanceof Player){
            return;
        }

        if(!$this->manager->isDragonEggEntity($event->getEntity())){
            return;
        }

        $event->cancel();
        $this->manager->registerHit($damager);
    }
}
