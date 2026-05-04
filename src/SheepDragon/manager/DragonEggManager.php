<?php
declare(strict_types=1);

namespace SheepDragon\manager;

use pocketmine\console\ConsoleCommandSender;
use pocketmine\entity\Entity;
use pocketmine\entity\Location;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskHandler;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use pocketmine\world\Position;
use pocketmine\world\World;
use SheepDragon\entity\DragonEggEntity;
use SheepDragon\Main;

final class DragonEggManager{

    private array $messages = [];
    private array $topRewards = [];
    private array $warzone = [];
    private array $eventSettings = [];

    private ?Entity $egg = null;
    private bool $running = false;
    private int $remainingSeconds = 0;
    private int $durationSeconds = 180;
    private int $autoIntervalSeconds = -1;
    private int $hitsPerTeleport = 20;
    private int $maxTeleports = 7;
    private int $teleportsDone = 0;
    private int $hitsOnStep = 0;
    private int $multiplierPercent = 100;
    private int $baseMultiplierPercent = 100;
    private int $multiplierPercentPerTeleport = 100;
    private string $eggType = "golden";
    private float $eggScale = 1.2;

    /** @var array<string,int> */
    private array $playerHits = [];
    /** @var array<string,float> */
    private array $lastHitAt = [];

    private ?TaskHandler $autoTask = null;
    private ?TaskHandler $eventTickTask = null;

    public function __construct(private Main $plugin){}

    public function reloadFromConfig() : void{
        $this->plugin->reloadConfig();
        $cfg = $this->plugin->getConfig();

        $this->messages = (array)$cfg->get("messages", []);
        $this->topRewards = (array)$cfg->get("top-rewards", []);
        $this->warzone = (array)$cfg->get("warzone", []);
        $this->eventSettings = (array)$cfg->get("event", []);

        $eggSettings = (array)($this->eventSettings["egg"] ?? []);
        $this->durationSeconds = max(10, (int)($this->eventSettings["duration-seconds"] ?? 180));
        $this->autoIntervalSeconds = (int)($this->eventSettings["auto-start-interval-seconds"] ?? -1);
        $this->hitsPerTeleport = max(1, (int)($this->eventSettings["hits-per-teleport"] ?? 20));
        $this->maxTeleports = max(1, (int)($this->eventSettings["max-teleports"] ?? 7));
        $this->baseMultiplierPercent = max(1, (int)($this->eventSettings["base-multiplier-percent"] ?? 100));
        $this->multiplierPercentPerTeleport = max(0, (int)($this->eventSettings["multiplier-percent-per-teleport"] ?? 100));
        $this->eggScale = max(0.1, (float)($eggSettings["scale"] ?? 1.2));
    }

    public function startAutoScheduler() : void{
        $this->autoTask?->cancel();
        if($this->autoIntervalSeconds <= 0){
            return;
        }

        $this->autoTask = $this->plugin->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            if($this->running || !(bool)$this->plugin->getConfig()->get("enabled", true)){
                return;
            }
            $this->startEvent();
        }), $this->autoIntervalSeconds * 20);
    }

    public function startEvent() : bool{
        if($this->running){
            return false;
        }
        $spawn = $this->findRandomPosition();
        if($spawn === null){
            return false;
        }

        $this->eggType = $this->rollEggType();
        $this->teleportsDone = 0;
        $this->hitsOnStep = 0;
        $this->multiplierPercent = $this->baseMultiplierPercent;
        $this->playerHits = [];
        $this->remainingSeconds = $this->durationSeconds;

        $this->egg = new DragonEggEntity(Location::fromObject($spawn->add(0.5, 0, 0.5), $spawn->getWorld()));
        $this->egg->setScale($this->eggScale);
        $this->egg->setNameTag($this->buildEggNameTag());
        $this->egg->setNameTagVisible();
        $this->egg->setNameTagAlwaysVisible();
        $this->egg->spawnToAll();

        $this->running = true;
        $this->broadcastLines("start-broadcast", [
            "{eggType}" => $this->eggType === "golden" ? "Doré" : "Classique",
            "{world}" => $spawn->getWorld()->getFolderName(),
            "{x}" => (string)$spawn->getFloorX(),
            "{y}" => (string)$spawn->getFloorY(),
            "{z}" => (string)$spawn->getFloorZ(),
            "{duration}" => (string)$this->durationSeconds
        ]);

        $this->eventTickTask?->cancel();
        $this->eventTickTask = $this->plugin->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            if(!$this->running){
                return;
            }
            $this->remainingSeconds--;
            if($this->remainingSeconds <= 0){
                $this->finishEvent();
            }
        }), 20);

        return true;
    }

    public function isDragonEggEntity(Entity $entity) : bool{
        return $this->running && $this->egg !== null && !$this->egg->isClosed() && $entity->getId() === $this->egg->getId();
    }

    public function registerHit(Player $player) : void{
        if(!$this->running){
            return;
        }

        $now = microtime(true);
        $name = $player->getName();
        $last = $this->lastHitAt[$name] ?? 0.0;
        if(($now - $last) < 1.0){
            return;
        }
        $this->lastHitAt[$name] = $now;

        $this->playerHits[$name] = ($this->playerHits[$name] ?? 0) + 1;
        $this->hitsOnStep++;

        if($this->hitsOnStep >= $this->hitsPerTeleport){
            $this->hitsOnStep = 0;
            $this->teleportsDone++;
            $this->multiplierPercent += $this->multiplierPercentPerTeleport;

            if($this->teleportsDone >= $this->maxTeleports){
                $this->applyDragonFireballEffect("final");
                $this->finishEvent();
                return;
            }

            $this->teleportEggNearby();
            $this->applyDragonFireballEffect("teleport");
            $this->broadcastLines("teleported", [
                "{multiplier}" => (string)$this->multiplierPercent,
                "{teleports}" => (string)$this->teleportsDone,
                "{maxTeleports}" => (string)$this->maxTeleports
            ]);
        }

        if($this->egg !== null && !$this->egg->isClosed()){
            $this->egg->setNameTag($this->buildEggNameTag());
        }
    }

    public function finishEvent() : void{
        if(!$this->running){
            return;
        }
        $this->eventTickTask?->cancel();
        $this->eventTickTask = null;

        if($this->egg !== null && !$this->egg->isClosed()){
            $this->egg->flagForDespawn();
        }
        $this->egg = null;

        $ranking = $this->getRanking();
        $this->broadcastLines("end-broadcast");
        if(count($ranking) === 0){
            $this->broadcastMessage("top-empty");
        }else{
            $rank = 1;
            foreach($ranking as $playerName => $hits){
                $this->broadcastMessage("top-line", ["{rank}" => (string)$rank, "{player}" => $playerName, "{hits}" => (string)$hits]);
                $this->dispatchRewards($rank, $playerName);
                $rank++;
            }
        }

        $this->running = false;
        $this->remainingSeconds = 0;
        $this->teleportsDone = 0;
        $this->hitsOnStep = 0;
        $this->playerHits = [];
        $this->lastHitAt = [];
    }

    public function forceStop(bool $announce) : void{ if($announce){$this->broadcastMessage("stopped");} $this->finishEvent(); }
    public function isRunning() : bool{ return $this->running; }
    public function getMessage(string $key, array $replace = []) : string{ return TextFormat::colorize((string)($this->messages["prefix"] ?? "") . strtr((string)($this->messages[$key] ?? $key), $replace)); }
    public function buildStatusMessage() : string{ return !$this->running ? $this->getMessage("status-idle") : $this->getMessage("status-running", ["{time}" => (string)$this->remainingSeconds, "{teleports}" => (string)$this->teleportsDone, "{maxTeleports}" => (string)$this->maxTeleports, "{multiplier}" => (string)$this->multiplierPercent]); }

    private function rollEggType() : string{ $egg = (array)($this->eventSettings["egg"] ?? []); $goldChance = max(0, min(100, (int)((array)($egg["golden"] ?? []))["chance"] ?? 75)); return mt_rand(1, 100) <= $goldChance ? "golden" : "classic"; }

    private function buildEggNameTag() : string{
        $egg = (array)($this->eventSettings["egg"] ?? []);
        $variant = (array)($egg[$this->eggType] ?? []);
        $lines = (array)($variant["nametag-lines"] ?? []);

        if(count($lines) === 0){
            $lines = [
                "§d🥚 Dragon Egg",
                "§fType: " . ($this->eggType === "golden" ? "§6Doré" : "§fClassique"),
                "§fMultiplicateur: §e{multiplier}%",
                "§fTéléportations: §e{teleports}/{maxTeleports}",
                "§fCoups palier: §e{hitsOnStep}/{hitsPerStep}"
            ];
        }

        $built = [];
        foreach($lines as $line){
            $built[] = strtr((string)$line, [
                "{multiplier}" => (string)$this->multiplierPercent,
                "{teleports}" => (string)$this->teleportsDone,
                "{maxTeleports}" => (string)$this->maxTeleports,
                "{hitsOnStep}" => (string)$this->hitsOnStep,
                "{hitsPerStep}" => (string)$this->hitsPerTeleport
            ]);
        }

        return implode("\n", $built);
    }

    private function teleportEggNearby() : void{
        if($this->egg === null || $this->egg->isClosed()){
            return;
        }
        $radiusCfg = (array)($this->eventSettings["teleport-radius"] ?? []);
        $min = max(1, (int)($radiusCfg["min"] ?? 8));
        $max = max($min, (int)($radiusCfg["max"] ?? 25));
        $distance = mt_rand($min, $max);
        $angle = mt_rand(0, 360);
        $dx = (int)round(cos(deg2rad($angle)) * $distance);
        $dz = (int)round(sin(deg2rad($angle)) * $distance);
        $pos = $this->egg->getPosition();
        $world = $pos->getWorld();
        $tx = $pos->getFloorX() + $dx;
        $tz = $pos->getFloorZ() + $dz;
        $ty = $world->getHighestBlockAt($tx, $tz) + 1;
        $this->egg->teleport(new Location($tx + 0.5, $ty, $tz + 0.5, $world, 0, 0));
    }

    private function applyDragonFireballEffect(string $trigger) : void{
        if($this->egg === null || $this->egg->isClosed()) return;
        $cfg = (array)($this->eventSettings["dragon-fireball-effect"] ?? []);
        if(!(bool)($cfg["enabled"] ?? true)) return;
        if($trigger === "teleport" && !(bool)($cfg["trigger-on-teleport"] ?? true)) return;
        if($trigger === "final" && !(bool)($cfg["trigger-on-final"] ?? true)) return;

        $radius = max(1.0, (float)($cfg["radius"] ?? 10));
        $horizontal = (float)($cfg["horizontal"] ?? 1.8);
        $vertical = (float)($cfg["vertical"] ?? 0.9);
        $burn = max(0, (int)($cfg["burn-seconds"] ?? 5));
        $box = $this->egg->getBoundingBox()->expandedCopy($radius, $radius, $radius);
        foreach($this->egg->getWorld()->getNearbyEntities($box) as $entity){
            if(!$entity instanceof Player) continue;
            $delta = $entity->getPosition()->subtractVector($this->egg->getPosition());
            $dir = $delta->lengthSquared() <= 0.0001 ? new Vector3(0, 0, 1) : $delta->normalize();
            $entity->setMotion(new Vector3($dir->x * $horizontal, $vertical, $dir->z * $horizontal));
            if($burn > 0){ $entity->setOnFire($burn); }
        }
    }

    private function broadcastMessage(string $key, array $replace = []) : void{ Server::getInstance()->broadcastMessage($this->getMessage($key, $replace)); }
    private function broadcastLines(string $key, array $replace = []) : void{ $prefix = (string)($this->messages["prefix"] ?? ""); foreach((array)($this->messages[$key] ?? []) as $line){ Server::getInstance()->broadcastMessage(TextFormat::colorize($prefix . strtr((string)$line, $replace))); } }
    private function dispatchRewards(int $rank, string $playerName) : void{ $commands = (array)($this->topRewards[(string)$rank] ?? []); if(count($commands) === 0){ return; } $console = new ConsoleCommandSender($this->plugin->getServer(), $this->plugin->getServer()->getLanguage()); foreach($commands as $command){ $this->plugin->getServer()->dispatchCommand($console, str_replace("{player}", $playerName, (string)$command)); } }
    private function getRanking() : array{ arsort($this->playerHits); return array_slice($this->playerHits, 0, 5, true); }

    private function findRandomPosition() : ?Position{
        $worldName = (string)($this->warzone["world"] ?? "world");
        $wm = $this->plugin->getServer()->getWorldManager();
        if(!$wm->isWorldLoaded($worldName)){ $wm->loadWorld($worldName); }
        $world = $wm->getWorldByName($worldName);
        if(!$world instanceof World){ return null; }
        $minX = (int)($this->warzone["min-x"] ?? -100); $maxX = (int)($this->warzone["max-x"] ?? 100);
        $minY = (int)($this->warzone["min-y"] ?? 65); $maxY = (int)($this->warzone["max-y"] ?? 90);
        $minZ = (int)($this->warzone["min-z"] ?? -100); $maxZ = (int)($this->warzone["max-z"] ?? 100);
        if($minX > $maxX || $minY > $maxY || $minZ > $maxZ){ return null; }
        $x = mt_rand($minX, $maxX); $z = mt_rand($minZ, $maxZ); $highestY = $world->getHighestBlockAt($x, $z); $y = max($minY, min($maxY, $highestY + 1));
        return new Position($x, $y, $z, $world);
    }
}
