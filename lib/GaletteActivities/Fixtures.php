<?php

/**
 * This file is part of Galette Activities plugin (https://galette.eu).
 * SPDX-FileCopyrightText: Copyright © 2024-2027 The Galette Team
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace GaletteActivities;

use Galette\Core\ObjectFactory;
use Galette\Core\Plugins\FixturesContext;
use Galette\Core\Plugins\FixturesProviderInterface;
use Galette\Entity\Adherent;
use Galette\Entity\Group;
use Galette\Entity\PaymentType;
use GaletteActivities\Entity\Activity;
use GaletteActivities\Entity\Subscription;
use RuntimeException;
use Safe\DateTimeImmutable;

/**
 * Sample activities and subscriptions for fixture members, run by dev:seed-fixtures
 *
 * Activities are found back by their name. Dates are relative to the current
 * day: some subscriptions are over, or about to be.
 *
 * @author Johan Cwiklinski <johan@x-tnd.be>
 * @phpstan-type SubscriptionData array{member: int, begin: int, days: int, method?: int, comment?: string}
 * @phpstan-type ActivityData array{
 *     name: string,
 *     type: string,
 *     price: string,
 *     comment: string,
 *     created: int,
 *     group?: int,
 *     subscriptions: list<SubscriptionData>
 * }
 */
class Fixtures implements FixturesProviderInterface
{
    /**
     * Activities; created and begin in days from today, group and members by position.
     * Subscriptions without payment method are not paid.
     *
     * @var list<ActivityData>
     */
    private const array ACTIVITIES = [
        [
            'name' => 'Yoga du mardi',
            'type' => 'SPO',
            'price' => '120',
            'comment' => 'Tous les mardis à 18 h 30, tapis fournis.',
            'created' => -420,
            'subscriptions' => [
                ['member' => 0, 'begin' => -120, 'days' => 365, 'method' => PaymentType::CHECK],
                ['member' => 1, 'begin' => -355, 'days' => 365, 'method' => PaymentType::TRANSFER],
                ['member' => 4, 'begin' => -390, 'days' => 365, 'method' => PaymentType::CASH],
                ['member' => 7, 'begin' => -10, 'days' => 365, 'comment' => 'Règlement attendu en fin de mois.'],
                ['member' => 10, 'begin' => -95, 'days' => 365, 'method' => PaymentType::CREDITCARD],
            ],
        ],
        [
            'name' => 'Atelier poterie',
            'type' => 'ART',
            'price' => '85.5',
            'comment' => 'Terre et cuisson comprises.',
            'created' => -300,
            'subscriptions' => [
                ['member' => 2, 'begin' => -170, 'days' => 180, 'method' => PaymentType::CHECK],
                ['member' => 5, 'begin' => -40, 'days' => 180, 'method' => PaymentType::CASH],
                ['member' => 8, 'begin' => -220, 'days' => 180],
                ['member' => 11, 'begin' => -25, 'days' => 180],
            ],
        ],
        [
            'name' => 'Chorale',
            'type' => 'MUS',
            'price' => '40',
            'comment' => 'Répétitions le jeudi soir, aucun niveau exigé.',
            'created' => -500,
            'subscriptions' => [
                ['member' => 1, 'begin' => -60, 'days' => 365, 'method' => PaymentType::CASH],
                ['member' => 3, 'begin' => -75, 'days' => 365, 'method' => PaymentType::TRANSFER],
                ['member' => 9, 'begin' => -450, 'days' => 365, 'method' => PaymentType::CHECK],
                ['member' => 12, 'begin' => -5, 'days' => 365],
            ],
        ],
        [
            'name' => 'Sorties des explorateurs',
            'type' => 'SPO',
            'price' => '25',
            'comment' => 'Réservées aux membres du groupe.',
            'created' => -200,
            'group' => 5,
            'subscriptions' => [
                ['member' => 0, 'begin' => -150, 'days' => 365, 'method' => PaymentType::CHECK],
                ['member' => 1, 'begin' => -150, 'days' => 365, 'method' => PaymentType::CHECK],
                ['member' => 2, 'begin' => -30, 'days' => 365],
            ],
        ],
        [
            'name' => 'Jeux de société',
            'type' => 'JEU',
            'price' => '',
            'comment' => 'Gratuit, le premier samedi du mois.',
            'created' => -250,
            'subscriptions' => [
                ['member' => 6, 'begin' => -100, 'days' => 365, 'method' => PaymentType::OTHER],
                ['member' => 13, 'begin' => -45, 'days' => 365, 'method' => PaymentType::OTHER],
            ],
        ],
        [
            'name' => 'Initiation à la photo',
            'type' => 'ART',
            'price' => '60',
            'comment' => 'Nouvelle activité, les inscriptions viennent d\'ouvrir.',
            'created' => -3,
            'subscriptions' => [],
        ],
    ];

    /**
     * Constructor
     *
     * @param ObjectFactory $factory Object factory
     */
    public function __construct(private readonly ObjectFactory $factory)
    {
    }

    /**
     * Create activities, and subscriptions of fixture members
     *
     * @param FixturesContext $context Fixtures context
     */
    public function seedFixtures(FixturesContext $context): string
    {
        $subscriptions = 0;
        foreach (self::ACTIVITIES as $data) {
            $activity = $this->addActivity($context, $data);
            $subscriptions += $this->addSubscriptions($context, $activity, $data);
        }

        return sprintf('Created %d activities and %d subscriptions', count(self::ACTIVITIES), $subscriptions);
    }

    /**
     * Create an activity
     *
     * @param FixturesContext $context Fixtures context
     * @param ActivityData    $data    Activity data
     */
    private function addActivity(FixturesContext $context, array $data): Activity
    {
        $activity = $this->factory->make(Activity::class);
        $valid = $activity->check([
            'name' => $data['name'],
            'type' => $data['type'],
            'price' => $data['price'],
            'comment' => $data['comment'],
            'id_group' => isset($data['group']) ? $context->getGroupId($data['group']) : null,
        ]);
        if (!$valid) {
            throw new RuntimeException(sprintf(
                'Invalid fixture activity %s: %s',
                $data['name'],
                implode(', ', $activity->getErrors())
            ));
        }
        $activity->store();

        //activities are always stored as created today
        $update = $context->zdb->update(ACTIVITIES_PREFIX . Activity::TABLE)
            ->set(['creation_date' => $this->getDate($data['created'])])
            ->where([Activity::PK => $activity->getId()]);
        $context->zdb->execute($update);

        return $activity;
    }

    /**
     * Subscribe fixture members to an activity
     *
     * @param FixturesContext $context  Fixtures context
     * @param Activity        $activity Activity
     * @param ActivityData    $data     Activity data
     *
     * @return int Number of subscriptions created
     */
    private function addSubscriptions(FixturesContext $context, Activity $activity, array $data): int
    {
        $candidates = $this->getCandidates($context, $activity);
        if ($candidates === []) {
            return 0;
        }

        $subscribed = [];
        foreach ($data['subscriptions'] as $values) {
            //with few members, positions wrap around: one subscription each
            $member = $candidates[$values['member'] % count($candidates)];
            if (isset($subscribed[$member])) {
                continue;
            }
            $subscribed[$member] = true;

            $begin = $this->getDate($values['begin']);
            $post = [
                'activity' => $activity->getId(),
                'member' => $member,
                'creation_date' => $begin,
                'subscription_date' => $begin,
                'end_date' => $this->getDate($values['begin'] + $values['days']),
                'comment' => $values['comment'] ?? '',
                //amount is the activity price
                'save' => true,
            ];
            if (isset($values['method'])) {
                $post['paid'] = true;
                $post['payment_method'] = $values['method'];
            }

            $subscription = $this->factory->make(Subscription::class);
            if (!$subscription->check($post)) {
                throw new RuntimeException(sprintf(
                    'Invalid fixture subscription for %s: %s',
                    $data['name'],
                    implode(', ', $subscription->getErrors())
                ));
            }
            $subscription->store();
        }

        return count($subscribed);
    }

    /**
     * Get fixture members who can subscribe to an activity
     *
     * Subscribing adds the member to the activity group, and nothing would
     * tell them apart on cleaning: only pick members already in it.
     *
     * @param FixturesContext $context  Fixtures context
     * @param Activity        $activity Activity
     *
     * @return list<int>
     */
    private function getCandidates(FixturesContext $context, Activity $activity): array
    {
        $members = array_values($context->members);
        if ($activity->getGroupId() === null) {
            return $members;
        }

        $select = $context->zdb->select(Group::GROUPSUSERS_TABLE)
            ->columns([Adherent::PK])
            ->where([Group::PK => $activity->getGroupId()]);
        $in_group = [];
        foreach ($context->zdb->execute($select) as $row) {
            $in_group[] = (int)$row[Adherent::PK];
        }
        return array_values(array_intersect($members, $in_group));
    }

    /**
     * Get date from a number of days relative to today
     *
     * @param int $days Days, negative in the past
     */
    private function getDate(int $days): string
    {
        return (new DateTimeImmutable('today'))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    /**
     * Remove fixture activities, with their subscriptions
     *
     * @param FixturesContext $context Fixtures context
     */
    public function cleanFixtures(FixturesContext $context): void
    {
        //subscriptions follow
        $delete = $context->zdb->delete(ACTIVITIES_PREFIX . Activity::TABLE);
        $delete->where->in('name', array_column(self::ACTIVITIES, 'name'));
        $context->zdb->execute($delete);
    }
}
