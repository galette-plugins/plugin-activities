<?php

/**
 * This file is part of Galette Activities plugin (https://galette.eu).
 * SPDX-FileCopyrightText: Copyright © 2024-2027 The Galette Team
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace GaletteActivities\tests\units;

use Galette\Core\Plugins\FixturesContext;
use Galette\Tests\GaletteTestCase;
use GaletteActivities\Entity\Activity;
use GaletteActivities\Entity\Subscription;
use GaletteActivities\tests\ActivitiesFixtures;

/**
 * Fixtures tests
 *
 * @author Johan Cwiklinski <johan@x-tnd.be>
 */
class Fixtures extends GaletteTestCase
{
    use ActivitiesFixtures;

    protected int $seed = 20270102103000;

    /**
     * Cleanup after each test method
     */
    public function tearDown(): void
    {
        $this->cleanActivities();
        parent::tearDown();
    }

    /**
     * Count rows of a plugin table
     *
     * @param string $table Table name, without prefixes
     */
    private function countRows(string $table): int
    {
        return $this->zdb->execute($this->zdb->select(ACTIVITIES_PREFIX . $table))->count();
    }

    /**
     * Test cleaning, seeding, and seeding again
     */
    public function testFixtures(): void
    {
        $member_one = $this->getMemberOne();
        $member_two = $this->getMemberTwo();
        $group = $this->createGroup('Fixtures group', [], [$member_one]);
        $this->logSuperAdmin();

        //data of the user must be kept
        $user_activity = $this->insertActivity('User activity');
        $this->insertSubscription($user_activity, $member_one->id);

        $context = new FixturesContext(
            zdb: $this->zdb,
            login: $this->login,
            preferences: $this->preferences,
            history: $this->history,
            plugins: $this->plugins,
            members: ['one' => $member_one->id, 'two' => $member_two->id],
            groups: ['group' => (int)$group->getId()]
        );
        $fixtures = $this->container->make(\GaletteActivities\Fixtures::class);

        //nothing seeded yet
        $fixtures->cleanFixtures($context);
        $this->assertSame(1, $this->countRows(Activity::TABLE));

        for ($i = 0; $i < 2; ++$i) {
            //two members for Yoga du mardi, Atelier poterie and Chorale, and Jeux de société; one in the group
            $this->assertSame('Created 6 activities and 9 subscriptions', $fixtures->seedFixtures($context));
            $this->assertSame(7, $this->countRows(Activity::TABLE));
            $this->assertSame(10, $this->countRows(Subscription::TABLE));
            $this->checkDates();

            //seeding does not change groups
            $this->assertTrue($this->isInGroup((int)$group->getId(), $member_one->id));
            $this->assertFalse($this->isInGroup((int)$group->getId(), $member_two->id));

            $fixtures->cleanFixtures($context);
            $this->assertSame(1, $this->countRows(Activity::TABLE));
            $this->assertSame(1, $this->countRows(Subscription::TABLE));
            $this->assertSame(1, $this->countSubscriptions($user_activity));
        }
    }

    /**
     * Without members nor groups, only activities are created
     */
    public function testWithoutMembers(): void
    {
        $context = new FixturesContext(
            zdb: $this->zdb,
            login: $this->login,
            preferences: $this->preferences,
            history: $this->history,
            plugins: $this->plugins
        );
        $fixtures = $this->container->make(\GaletteActivities\Fixtures::class);
        $this->assertSame('Created 6 activities and 0 subscriptions', $fixtures->seedFixtures($context));
    }

    /**
     * Check members subscribe in the past, once the activity exists
     */
    private function checkDates(): void
    {
        $today = date('Y-m-d');
        $select = $this->zdb->select(ACTIVITIES_PREFIX . Subscription::TABLE, 's')
            ->join(
                ['a' => PREFIX_DB . ACTIVITIES_PREFIX . Activity::TABLE],
                's.id_activity = a.id_activity',
                ['name', 'activity_date' => 'creation_date']
            );
        foreach ($this->zdb->execute($select) as $row) {
            if ($row['name'] === 'User activity') {
                continue;
            }
            $this->assertLessThanOrEqual($row['subscription_date'], $row['activity_date'], $row['name']);
            $this->assertLessThanOrEqual($today, $row['subscription_date'], $row['name']);
            $this->assertGreaterThan($row['subscription_date'], $row['end_date'], $row['name']);
        }
    }
}
