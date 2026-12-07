<?php
namespace Pes\Model\Repository\Association;

use Pes\Model\Repository\RepoAssotiatedManyInterface;
use Pes\Model\Entity\PersistableEntityInterface;
use Pes\Model\RowData\RowDataInterface;

use Pes\Model\Repository\Association\Exception\BadTypeOfIterableParameterMember;
use Pes\Model\Repository\Exception\BadReturnedTypeException;

/**
 * Description of AssociationOneToManyFactory
 *
 * @author pes2704
 */
abstract class AssociationOneToManyAbstract extends AssociationAbstract implements AssociationOneToManyInterface {

    /**
     * @var RepoAssotiatedManyInterface
     */
    protected $childRepo;

    /**
     * Last-seen children per parent object id (spl_object_id), set at hydrate and after sync.
     *
     * @var array<int, list<PersistableEntityInterface>>
     */
    private array $lastChildrenByParentOid = [];

    /**
     *
     * @param RepoAssotiatedManyInterface $childRepo Repo pro získání, ukládání a mazání asociovaných entit.
     */
    public function __construct( RepoAssotiatedManyInterface $childRepo) {
        $this->childRepo = $childRepo;
    }

    /**
     * Metoda získá pole potomkovských entit z potomkovského repository pomocí metody findByReference(). Hodnoty polí reference naplní z rodičovských dat.
     *
     *
     * @param PersistableEntityInterface $parentEntity
     * @param RowDataInterface $parentRowData
     * @return void
     */
    public function recreateChildEntities(PersistableEntityInterface $parentEntity, RowDataInterface $parentRowData): void {
        $childEntities = $this->childRepo->findByParentData($this->getReferenceName(), $parentRowData);
        if (!is_iterable($childEntities)) {
            $rcls = get_class($this->childRepo);
            $acls = get_called_class();
            throw new BadReturnedTypeException("Potomkovské entity získané z potomkovského repo {$rcls}->findByParentData() v asociaci OneToMany $acls není iterovatelná.");
        }
        $this->hydrateChild($parentEntity, $childEntities);
        $this->rememberHydratedChildren($parentEntity, $childEntities);
    }

    /**
     *
     * @param PersistableEntityInterface $parentEntity
     * @return void
     */
    public function addEntities(PersistableEntityInterface $parentEntity): void {
        $this->extractChild($parentEntity, $childValue);
        if(!is_iterable($childValue)) {
            $ecls = get_class($parentEntity);
            $acls = get_called_class();
            throw new BadReturnedTypeException("Hodnota získaná z rodičovské entity typu $ecls metodou {$acls}->extractChild() není iterovatelná.");
        }
        foreach ($childValue as $childEntity) {
            /** @var PersistableEntityInterface $childEntity */
            if (!$childEntity instanceof PersistableEntityInterface) {
                $cls = PersistableEntityInterface::class;
                throw new BadTypeOfIterableParameterMember("Prvky předaného iterable parametru metody musí být typu $cls");
            }
            if ($childEntity->isLocked() || $childEntity->isPersisted()) {
                continue;
            }
            $this->childRepo->addChild($childEntity);
        }
        $this->rememberHydratedChildren($parentEntity, $childValue);
    }

    public function removeEntities(PersistableEntityInterface $parentEntity): void {
        $this->extractChild($parentEntity, $childValue);
        if(!is_iterable($childValue)) {
            $ecls = get_class($parentEntity);
            $acls = get_called_class();
            throw new BadReturnedTypeException("Hodnota získaná z rodičovské entity typu $ecls metodou {$acls}->extractChild() není iterovatelná.");
        }
        foreach ($childValue as $childEntity) {
            /** @var PersistableEntityInterface $childEntity */
            if (!$childEntity instanceof PersistableEntityInterface) {
                $cls = PersistableEntityInterface::class;
                throw new BadTypeOfIterableParameterMember("Prvky předaného iterable parametru metody musí být typu $cls");
            }
            if ($childEntity->isLocked() || !$childEntity->isPersisted()) {
                continue;
            }
            $this->childRepo->removeChild($childEntity);
        }
    }

    /**
     * Zachytí late mutace kolekce dětí před flushChildRepo.
     */
    public function syncForFlush(PersistableEntityInterface $parentEntity): void {
        $this->extractChild($parentEntity, $childValue);
        if (!is_iterable($childValue)) {
            $ecls = get_class($parentEntity);
            $acls = get_called_class();
            throw new BadReturnedTypeException("Hodnota získaná z rodičovské entity typu $ecls metodou {$acls}->extractChild() není iterovatelná.");
        }

        $current = [];
        $currentOids = [];
        foreach ($childValue as $childEntity) {
            if (!$childEntity instanceof PersistableEntityInterface) {
                $cls = PersistableEntityInterface::class;
                throw new BadTypeOfIterableParameterMember("Prvky předaného iterable parametru metody musí být typu $cls");
            }
            $current[] = $childEntity;
            $currentOids[spl_object_id($childEntity)] = true;
            if (!$childEntity->isLocked() && !$childEntity->isPersisted()) {
                $this->childRepo->addChild($childEntity);
            }
        }

        $oid = spl_object_id($parentEntity);
        $previousList = $this->lastChildrenByParentOid[$oid] ?? [];
        foreach ($previousList as $previous) {
            if (!isset($currentOids[spl_object_id($previous)])) {
                if ($previous->isPersisted() && !$previous->isLocked()) {
                    $this->childRepo->removeChild($previous);
                }
                // Phase B: discard locked non-persisted previous removed before first flush
            }
        }

        $this->rememberHydratedChildren($parentEntity, $current);
    }

    /**
     * @param iterable<PersistableEntityInterface> $childEntities
     */
    protected function rememberHydratedChildren(PersistableEntityInterface $parentEntity, iterable $childEntities): void {
        $list = [];
        foreach ($childEntities as $childEntity) {
            if ($childEntity instanceof PersistableEntityInterface) {
                $list[] = $childEntity;
            }
        }
        $this->lastChildrenByParentOid[spl_object_id($parentEntity)] = $list;
    }
}
