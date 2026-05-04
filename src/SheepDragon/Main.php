<?php
declare(strict_types=1);

namespace SheepDragon;

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\entity\EntityDataHelper;
use pocketmine\entity\EntityFactory;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\plugin\PluginBase;
use pocketmine\world\World;
use SheepDragon\entity\DragonEggEntity;
use SheepDragon\listener\DragonEggListener;
use SheepDragon\manager\DragonEggManager;

final class Main extends PluginBase{

    private DragonEggManager $dragonEggManager;

    protected function onEnable() : void{
        @mkdir($this->getDataFolder());
        $this->saveDefaultConfig();

        EntityFactory::getInstance()->register(
            DragonEggEntity::class,
            static function(World $world, CompoundTag $nbt) : DragonEggEntity{
                return new DragonEggEntity(EntityDataHelper::parseLocation($nbt, $world));
            },
            ["minecraft:ender_dragon", "DragonEgg"]
        );

        $this->dragonEggManager = new DragonEggManager($this);
        $this->dragonEggManager->reloadFromConfig();
        $this->dragonEggManager->startAutoScheduler();

        $this->getServer()->getPluginManager()->registerEvents(new DragonEggListener($this->dragonEggManager), $this);

        $this->getLogger()->info("SheepDragon activé.");
    }

    protected function onDisable() : void{
        $this->dragonEggManager->forceStop(false);
    }

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
        if(strtolower($command->getName()) !== "sheepdragon"){
            return false;
        }

        $sub = strtolower($args[0] ?? "");
        switch($sub){
            case "start":
                if(!$this->dragonEggManager->startEvent()){
                    $sender->sendMessage($this->dragonEggManager->getMessage("already-running"));
                    return true;
                }
                $sender->sendMessage($this->dragonEggManager->getMessage("started-manual"));
                return true;

            case "stop":
                if(!$this->dragonEggManager->isRunning()){
                    $sender->sendMessage($this->dragonEggManager->getMessage("no-running"));
                    return true;
                }
                $this->dragonEggManager->forceStop(true);
                $sender->sendMessage($this->dragonEggManager->getMessage("stopped"));
                return true;

            case "reload":
                $this->dragonEggManager->reloadFromConfig();
                $this->dragonEggManager->startAutoScheduler();
                $sender->sendMessage($this->dragonEggManager->getMessage("reloaded"));
                return true;

            case "status":
                $sender->sendMessage($this->dragonEggManager->buildStatusMessage());
                return true;

            default:
                $sender->sendMessage($this->dragonEggManager->getMessage("usage"));
                return true;
        }
    }
}
