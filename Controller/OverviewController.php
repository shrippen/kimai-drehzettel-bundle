<?php

namespace KimaiPlugin\DrehzettelBundle\Controller;

use App\Controller\AbstractController;
use KimaiPlugin\DrehzettelBundle\Domain\AzvBalance;
use KimaiPlugin\DrehzettelBundle\Domain\Units;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;
use KimaiPlugin\DrehzettelBundle\Repository\EngagementRepository;
use KimaiPlugin\DrehzettelBundle\Service\AzvService;
use KimaiPlugin\DrehzettelBundle\Service\EngagementAccess;
use KimaiPlugin\DrehzettelBundle\Service\EngagementTotals;
use KimaiPlugin\DrehzettelBundle\Service\PageSetups;
use KimaiPlugin\DrehzettelBundle\Service\UpdateCheck;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(path: '/drehzettel')]
#[IsGranted('drehzettel')]
class OverviewController extends AbstractController
{
    public function __construct(
        private readonly EngagementRepository $engagements,
        private readonly EngagementAccess $access,
        private readonly PageSetups $pages,
        private readonly AzvService $azv,
        private readonly EngagementTotals $totals,
        private readonly UpdateCheck $updates,
    ) {
    }

    #[Route(path: '/', name: 'drehzettel_overview', methods: ['GET'])]
    public function index(): Response
    {
        $manages = $this->access->canManage();
        $engagements = $manages ? $this->engagements->findAllSorted() : $this->engagements->findForUser($this->getUser());

        return $this->render('@Drehzettel/drehzettel/overview.html.twig', [
            'page_setup' => $this->pages->create('drehzettel_overview'),
            'engagements' => $engagements,
            'manages' => $manages,
            'today' => new \DateTimeImmutable('today'),
            'azv' => $this->azvByEngagement($engagements),
            'totals' => $this->totalsByEngagement($engagements),
            'version' => $this->updates->version(),
            'update_check' => $this->updates->isEnabled(),
        ]);
    }

    /**
     * AZV credit up to today (or the engagement end) of the engagements that earn it.
     *
     * @param list<Engagement> $engagements
     * @return array<int, AzvBalance>
     */
    private function azvByEngagement(array $engagements): array
    {
        $balances = [];
        foreach ($engagements as $engagement) {
            $balance = $this->azv->current($engagement);
            if ($balance->eligible) {
                $balances[$engagement->getId()] = $balance;
            }
        }

        return $balances;
    }

    /**
     * Raw values for Kimai's filters: seconds and currency units, null where
     * the engagement cannot be calculated.
     *
     * @param list<Engagement> $engagements
     * @return array<int, ?array{work: int, surcharges: int, pay: ?float, account: ?array{seconds: int, value: ?float}}>
     */
    private function totalsByEngagement(array $engagements): array
    {
        $all = $this->totals->all($engagements);
        $totals = [];
        foreach ($engagements as $engagement) {
            $total = $all[$engagement->getId()];
            if ($total === null) {
                $totals[$engagement->getId()] = null;
                continue;
            }

            $sums = $total->sums;
            $account = $total->account;
            $totals[$engagement->getId()] = [
                'work' => $sums->work * Units::SECONDS_PER_MINUTE,
                'surcharges' => $sums->surcharges() * Units::SECONDS_PER_MINUTE,
                'pay' => $engagement->getGageCents() > 0 ? Units::amount($sums->cents) : null,
                'account' => $account === null ? null : ['seconds' => $account->minutes * Units::SECONDS_PER_MINUTE, 'value' => $account->cents === null ? null : Units::amount($account->cents)],
            ];
        }

        return $totals;
    }
}
