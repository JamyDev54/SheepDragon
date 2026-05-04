<?php
declare(strict_types=1);

namespace SheepDragon\command;

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use SheepDragon\manager\DragonEggManager;

final class SheepDragonCommand extends Command{

    public function __construct(private DragonEggManager $manager){
        parent::__construct("sheepdragon", "Gérer l'événement Dragon Egg", "/sheepdragon <start|stop|reload|status>", ["dragonegg", "sdragon"]);
        $this->setPermission("sheepdragon.command.admin");
    }

    public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
        if(!$this->testPermission($sender)){
            return;
        }

        $sub = strtolower($args[0] ?? "");
        switch($sub){
            case "start":
                if(!$this->manager->startEvent()){
                    $sender->sendMessage($this->manager->getMessage("already-running"));
                    return;
                }
                $sender->sendMessage($this->manager->getMessage("started-manual"));
                return;

            case "stop":
                if(!$this->manager->isRunning()){
                    $sender->sendMessage($this->manager->getMessage("no-running"));
                    return;
                }
                $this->manager->forceStop(true);
                $sender->sendMessage($this->manager->getMessage("stopped"));
                return;

            case "reload":
                $this->manager->reloadFromConfig();
                $this->manager->startAutoScheduler();
                $sender->sendMessage($this->manager->getMessage("reloaded"));
                return;

            case "status":
                $sender->sendMessage($this->manager->buildStatusMessage());
                return;

            default:
                $sender->sendMessage($this->manager->getMessage("usage"));
        }
    }
}
