<?php

/**
 * This file is part of Galette Activities plugin (https://galette.eu).
 * SPDX-FileCopyrightText: Copyright © 2024-2026 The Galette Team
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace GaletteActivities\tests\units;

use Galette\Tests\GaletteTestCase;
use GaletteActivities\tests\ActivitiesFixtures;

/**
 * Subscription tests
 *
 * @author Johan Cwiklinski <johan@x-tnd.be>
 */
class Subscription extends GaletteTestCase
{
    use ActivitiesFixtures;

    protected int $seed = 20240817102541;

    /**
     * Cleanup after each test method
     */
    public function tearDown(): void
    {
        $delete = $this->zdb->delete(ACTIVITIES_PREFIX . \GaletteActivities\Entity\Subscription::TABLE);
        $this->zdb->execute($delete);

        $delete = $this->zdb->delete(ACTIVITIES_PREFIX . \GaletteActivities\Entity\Activity::TABLE);
        $this->zdb->execute($delete);

        $delete = $this->zdb->delete(\Galette\Entity\Group::GROUPSUSERS_TABLE);
        $this->zdb->execute($delete);

        $delete = $this->zdb->delete(\Galette\Entity\Group::TABLE);
        $this->zdb->execute($delete);

        parent::tearDown();
    }

    /**
     * Test empty
     */
    public function testEmpty(): void
    {
        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class);

        $this->assertNull($subscription->getId());
        $this->assertNull($subscription->getActivityId());
        $this->assertNull($subscription->getActivity());
        $this->assertNull($subscription->getMemberId());
        $this->assertNull($subscription->getMember());
        $this->assertTrue($subscription->isPaid());
        $this->assertNull($subscription->getAmount());
        $this->assertSame(6, $subscription->getPaymentMethod());
        $this->assertSame('Other', $subscription->getPaymentMethodName());
        $this->assertNotSame('', $subscription->getCreationDate());
        $this->assertSame('', $subscription->getSubscriptionDate());
        $this->assertSame('', $subscription->getEndDate());
        $this->assertSame('', $subscription->getComment());
        $this->assertSame('subscription-paid', $subscription->getRowClass());
    }

    /**
     * Errors are empty before any check
     */
    public function testErrorsBeforeCheck(): void
    {
        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class);
        $this->assertSame([], $subscription->getErrors());
    }

    /**
     * Test add and update
     */
    public function testCrud(): void
    {
        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class);
        $subscriptions = $this->container->make(\GaletteActivities\Repository\Activities::class);

        //ensure the table is empty
        $this->assertCount(0, $subscriptions->getList());

        //bootstrap data
        $activity = $this->container->make(\GaletteActivities\Entity\Activity::class);
        $data = [
            'name' => 'Activity for subscriptions',
            'comment' => 'Comment ' . $this->seed,
            'price' => 42.0,
        ];
        $this->assertTrue($activity->check($data));
        $activity->store();

        $group = $this->container->make(\Galette\Entity\Group::class);
        $group->setName('Subscribed group');
        $group->store();

        $gactivity = $this->container->make(\GaletteActivities\Entity\Activity::class);
        $data = [
            'name' => 'Activity with a group',
            'comment' => 'Comment for group/activity ' . $this->seed,
            'price' => 5.0,
            \Galette\Entity\Group::PK => $group->getId()
        ];
        $this->assertTrue($gactivity->check($data));
        $gactivity->store();

        $activity_id = $activity->getId();
        $gactivity_id = $gactivity->getId();
        $member_one = $this->getMemberOne();

        //Missing required data
        $data = [
        ];
        $this->assertFalse($subscription->check($data));
        $this->assertSame(
            [
                'Activity is mandatory',
                'Member is mandatory',
                'Subscription date is mandatory',
                'End date is mandatory'
            ],
            $subscription->getErrors()
        );
        $this->expectLogEntry(
            \Analog\Analog::ERROR,
            'Activity is mandatory',
        );

        $data = [
            'activity' => $activity_id,
        ];
        $this->assertFalse($subscription->check($data));
        $this->assertSame(
            [
                'Member is mandatory',
                'Subscription date is mandatory',
                'End date is mandatory'
            ],
            $subscription->getErrors()
        );
        $this->expectLogEntry(
            \Analog\Analog::ERROR,
            'Member is mandatory',
        );

        $data = [
            'activity' => $activity_id,
            'member' => $member_one->id,
        ];
        $this->assertFalse($subscription->check($data));
        $this->assertSame(
            [
                'Subscription date is mandatory',
                'End date is mandatory'
            ],
            $subscription->getErrors()
        );
        $this->expectLogEntry(
            \Analog\Analog::ERROR,
            'Subscription date is mandatory',
        );

        $data = [
            'activity' => $activity_id,
            'member' => $member_one->id,
            'subscription_date' => 'notadate',
        ];
        $this->assertFalse($subscription->check($data));
        $this->assertSame(
            [
                '- Wrong date format (Y-m-d) for Subscription date!',
                'End date is mandatory'
            ],
            $subscription->getErrors()
        );
        $this->expectLogEntry(
            \Analog\Analog::ERROR,
            '- Wrong date format (Y-m-d) for Subscription date!',
        );

        $data = [
            'activity' => $activity_id,
            'member' => $member_one->id,
            'subscription_date' => '2024-08-17',
            'end_date' => '2025-08-17',
            'comment' => 'Comment ' . $this->seed,
            'save' => 1,
        ];
        $this->assertTrue($subscription->check($data));
        $this->assertSame(42.0, $subscription->getAmount());
        $this->assertSame(42.0, $subscription->getAmountFromActivity());
        $this->assertSame([], $subscription->getErrors());
        $subscription->store();
        $subscription_id = $subscription->getId();

        //member is not part of any group
        $this->assertCount(0, $member_one->getGroups());

        $this->assertFalse($subscription->isPaid());
        //by default, amount is set to activity price
        $this->assertSame(42.0, $subscription->getAmount());
        $this->assertSame('2024-08-17', $subscription->getSubscriptionDate());
        $this->assertSame('2025-08-17', $subscription->getEndDate());
        $this->assertSame('subscription-notpaid', $subscription->getRowClass());
        $this->assertSame($activity_id, $subscription->getActivityId());
        $this->assertSame($member_one->id, $subscription->getMemberId());
        $this->assertEquals($activity, $subscription->getActivity());
        $this->assertSame($member_one->id, $subscription->getMember()->id);

        //reload
        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class, ['args' => $subscription_id]);
        $data += [
            'paid' => 0,
            'payment_amount' => 21.0,
            'payment_method' => 1,
        ];
        $this->assertTrue($subscription->check($data));
        $this->assertSame(21.0, $subscription->getAmount());
        $this->assertSame(42.0, $subscription->getAmountFromActivity());
        $subscription->store();

        $this->assertFalse($subscription->isPaid());
        $this->assertSame(21.0, $subscription->getAmount());
        $this->assertSame('subscription-notpaid', $subscription->getRowClass());
        $this->assertSame(1, $subscription->getPaymentMethod());
        $this->assertSame('Cash', $subscription->getPaymentMethodName());

        //remove subscription
        $subscription->remove();
        $this->assertNotFound(fn() => $this->container->make(\GaletteActivities\Entity\Subscription::class)->load($subscription_id));

        //create a subscription with a group
        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class);
        $data = [
            'activity' => $gactivity_id,
            'member' => $member_one->id,
            'subscription_date' => (new \DateTime())->format('Y-m-d'),
            'end_date' => (new \DateTime())->modify('+1 year')->format('Y-m-d'),
            'comment' => 'Comment ' . $this->seed,
        ];
        $this->assertTrue($subscription->check($data));
        $subscription->store();

        //member is part activity linked group
        $member_one->loadGroups();
        $groups = $member_one->getGroups();
        $this->assertCount(1, $groups);

        //no duplicate on subscriptions
        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class);
        $data = [
            'activity' => $gactivity_id,
            'member' => $member_one->id,
            'subscription_date' => (new \DateTime())->format('Y-m-d'),
            'end_date' => (new \DateTime())->modify('+1 year')->format('Y-m-d'),
            'comment' => 'Comment ' . $this->seed,
        ];
        $this->assertFalse($subscription->check($data));
        $this->assertSame(
            [
                'Subscription already exists for this member and activity'
            ],
            $subscription->getErrors()
        );
        $this->expectLogEntry(
            \Analog\Analog::ERROR,
            'Subscription already exists for this member and activity',
        );
    }

    /**
     * Test load error
     */
    public function testLoadError(): void
    {
        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class);
        $this->expectException(\GaletteActivities\NotFoundException::class);
        $subscription->load(999);
    }

    /**
     * Check and store a subscription
     *
     * @param int                                     $activity     Activity ID
     * @param int                                     $member       Member ID
     * @param ?\GaletteActivities\Entity\Subscription $subscription Subscription to change, a new one if null
     */
    private function storeSubscription(
        int $activity,
        int $member,
        ?\GaletteActivities\Entity\Subscription $subscription = null
    ): \GaletteActivities\Entity\Subscription {
        $subscription ??= $this->container->make(\GaletteActivities\Entity\Subscription::class);
        $this->assertTrue($subscription->check([
            'activity' => $activity,
            'member' => $member,
            'subscription_date' => date('Y-m-d'),
            'end_date' => date('Y-m-d', strtotime('+1 year')),
        ]));
        $subscription->store();
        return $subscription;
    }

    /**
     * Members already in the activity group can subscribe
     */
    public function testStoreMemberAlreadyInGroup(): void
    {
        $member_one = $this->getMemberOne();
        $group = $this->createGroup('Activity group', [], [$member_one]);
        $activity = $this->insertActivity('Climbing', $group->getId());

        $this->storeSubscription($activity, $member_one->id);
        $this->assertSame(1, $this->countSubscriptions($activity));
        $this->assertTrue($this->isInGroup($group->getId(), $member_one->id));
    }

    /**
     * Duplicates are refused without breaking the transaction opened by the caller
     */
    public function testDuplicateInTransaction(): void
    {
        $member_one = $this->getMemberOne();
        $activity = $this->insertActivity('Climbing');
        $this->insertSubscription($activity, $member_one->id);

        $this->zdb->connection->beginTransaction();
        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class);
        $this->assertFalse($subscription->check([
            'activity' => $activity,
            'member' => $member_one->id,
            'subscription_date' => date('Y-m-d'),
            'end_date' => date('Y-m-d', strtotime('+1 year')),
        ]));
        $this->assertSame(['Subscription already exists for this member and activity'], $subscription->getErrors());
        $this->expectLogEntry(\Analog\Analog::ERROR, 'Subscription already exists for this member and activity');

        //transaction is still usable
        $this->insertActivity('Hiking');
        $this->zdb->connection->commit();
        $this->assertSame(1, $this->countSubscriptions($activity));
    }

    /**
     * Members join the group of their new activity, and stay in the previous one
     */
    public function testChangeActivityJoinsGroup(): void
    {
        $member_one = $this->getMemberOne();
        $climbing_group = $this->createGroup('Climbing group');
        $hiking_group = $this->createGroup('Hiking group');
        $climbing = $this->insertActivity('Climbing', $climbing_group->getId());
        $hiking = $this->insertActivity('Hiking', $hiking_group->getId());

        $subscription = $this->storeSubscription($climbing, $member_one->id);
        $this->assertTrue($this->isInGroup($climbing_group->getId(), $member_one->id));
        $this->assertFalse($this->isInGroup($hiking_group->getId(), $member_one->id));

        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class, ['args' => (int)$subscription->getId()]);
        $this->storeSubscription($hiking, $member_one->id, $subscription);
        $this->assertTrue($this->isInGroup($hiking_group->getId(), $member_one->id));
        $this->assertTrue($this->isInGroup($climbing_group->getId(), $member_one->id));
        $this->assertSame(0, $this->countSubscriptions($climbing));

        //storing again without changing activity does not join the group again
        $this->zdb->execute($this->zdb->delete(\Galette\Entity\Group::GROUPSUSERS_TABLE));
        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class, ['args' => (int)$subscription->getId()]);
        $this->storeSubscription($hiking, $member_one->id, $subscription);
        $this->assertFalse($this->isInGroup($hiking_group->getId(), $member_one->id));
        $this->assertSame(1, $this->countSubscriptions($hiking));
    }

    /**
     * Assert subscription data is refused
     *
     * @param array<string,mixed> $data   Subscription data, merged with valid ones
     * @param array<string>       $errors Expected errors
     */
    private function expectInvalid(array $data, array $errors): void
    {
        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class);
        $this->assertFalse($subscription->check($data + [
            'subscription_date' => date('Y-m-d'),
            'end_date' => date('Y-m-d', strtotime('+1 year')),
        ]));
        $this->assertSame($errors, $subscription->getErrors());
        $this->expectLogEntry(\Analog\Analog::ERROR, 'Some errors has been threw attempting to edit/store a subscription');
    }

    /**
     * Activity and member must exist
     */
    public function testCheckActivityAndMemberExist(): void
    {
        $member_one = $this->getMemberOne();
        $activity = $this->insertActivity('Climbing');

        $this->expectInvalid(['activity' => $activity + 1000, 'member' => $member_one->id], ['No activity #' . ($activity + 1000) . '.']);
        $this->expectInvalid(['activity' => $activity, 'member' => $member_one->id + 1000], ['No member #' . ($member_one->id + 1000) . '.']);
    }

    /**
     * End date cannot be before subscription date
     */
    public function testCheckDates(): void
    {
        $member_one = $this->getMemberOne();
        $activity = $this->insertActivity('Climbing');

        $this->expectInvalid(
            [
                'activity' => $activity,
                'member' => $member_one->id,
                'subscription_date' => '2026-09-26',
                'end_date' => '2026-09-25',
            ],
            ['End date must not be before subscription date.']
        );

        //same day is fine
        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class);
        $this->assertTrue($subscription->check([
            'activity' => $activity,
            'member' => $member_one->id,
            'subscription_date' => '2026-09-26',
            'end_date' => '2026-09-26',
        ]));
    }

    /**
     * Amounts accept comma decimal separator and zero; new subscriptions default to activity price,
     * existing ones can be cleared
     */
    public function testCheckAmount(): void
    {
        $member_one = $this->getMemberOne();
        $activity = $this->insertActivity('Climbing');
        $data = [
            'activity' => $activity,
            'member' => $member_one->id,
            'subscription_date' => date('Y-m-d'),
            'end_date' => date('Y-m-d', strtotime('+1 year')),
            'save' => '1',
        ];

        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class);
        $this->assertTrue($subscription->check($data + ['payment_amount' => '12,50']));
        $this->assertSame(12.5, $subscription->getAmount());

        $this->assertTrue($subscription->check($data + ['payment_amount' => '0']));
        $this->assertSame(0.0, $subscription->getAmount());

        //activity price, from fixtures
        $this->assertTrue($subscription->check($data + ['payment_amount' => '']));
        $this->assertSame(10.0, $subscription->getAmount());
        $subscription->store();

        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class, ['args' => (int)$subscription->getId()]);
        $this->assertTrue($subscription->check($data + ['payment_amount' => '']));
        $this->assertNull($subscription->getAmount());
        $subscription->store();
        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class, ['args' => (int)$subscription->getId()]);
        $this->assertNull($subscription->getAmount());

        $this->expectInvalid($data + ['payment_amount' => 'twelve'], ['Amount must be a number.']);
    }

    /**
     * Amounts have no more decimals than the currency, unless they already are stored or are the activity price
     */
    public function testCheckAmountDecimals(): void
    {
        $member_one = $this->getMemberOne();
        $activity = $this->insertActivity('Climbing', id_group: null, data: ['price' => 12.5]);
        $data = [
            'activity' => $activity,
            'member' => $member_one->id,
            'subscription_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'save' => '1',
        ];

        $this->preferences->pref_currency = 'EUR';
        $this->expectInvalid($data + ['payment_amount' => '12.345'], ['Amount cannot have more than 2 decimals']);

        $this->preferences->pref_currency = 'XPF';
        $this->expectInvalid($data + ['payment_amount' => '7.25'], ['Decimals are not allowed in amounts']);

        //activity price, given or not
        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class);
        $this->assertTrue($subscription->check($data + ['payment_amount' => '12.5']));
        $this->assertTrue($subscription->check($data + ['payment_amount' => '']));
        $this->assertSame(12.5, $subscription->getAmount());

        //amount in database
        $id = $this->insertSubscription($activity, $member_one->id, ['payment_amount' => 7.25]);
        $subscription = $this->container->make(\GaletteActivities\Entity\Subscription::class, ['args' => $id]);
        $this->assertTrue($subscription->check($data + ['payment_amount' => '7.25']));
        $this->assertSame(7.25, $subscription->getAmount());
    }
}
