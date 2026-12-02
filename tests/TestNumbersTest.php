<?php

declare(strict_types=1);

namespace Lavendla\PersonalIdentityNumber\Tests;

use DateTimeImmutable;
use Lavendla\PersonalIdentityNumber\Enums\Scheme;
use Lavendla\PersonalIdentityNumber\ParseOptions;
use Lavendla\PersonalIdentityNumber\PersonalIdentityNumber;
use Lavendla\PersonalIdentityNumber\TestNumbers;
use OutOfRangeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TestNumbersTest extends TestCase
{
    #[Test]
    #[DataProvider('pooledSchemes')]
    public function itPoolsNumbersForTheScheme(Scheme $scheme): void
    {
        $this->assertNotEmpty(TestNumbers::pool($scheme));
    }

    /**
     * The pool's whole promise is that a drawn value is a usable identity
     * number, so the library validates its own data rather than trusting the
     * source files to have stayed well-formed through codegen.
     */
    #[Test]
    #[DataProvider('pooledSchemes')]
    public function itPoolsOnlyValidNumbers(Scheme $scheme): void
    {
        // After the newest cohort's last birth date. Skatteverket's 2026 series
        // runs to 2026-12-31, and a birth date in the future is implausible
        // rather than invalid — so an earlier reference date would fail two
        // hundred perfectly good numbers and say nothing about the pool.
        $options = new ParseOptions(new DateTimeImmutable('2027-01-01'));

        $invalid = array_filter(
            TestNumbers::pool($scheme),
            static fn(string $number): bool => ! PersonalIdentityNumber::validates(
                $number,
                $scheme->country(),
                $options,
            ),
        );

        $this->assertSame([], $invalid);
    }

    /**
     * MedCom publishes 36 test CPR numbers and all of them fit inside the pool
     * size. 0.3.0 shipped one: the pool filter read each CPR number as a Swedish
     * YYYYMMDD date, so a DDMMYY value such as 0104909989 looked like month 90.
     */
    #[Test]
    public function itPoolsEveryPublishedDanishNumber(): void
    {
        $this->assertCount(36, TestNumbers::pool(Scheme::DkCprNumber));
    }

    /**
     * DVV publishes 22 distinct test codes for its e-identification test
     * environment, all of which fit inside the pool size.
     */
    #[Test]
    public function itPoolsEveryPublishedFinnishCode(): void
    {
        $this->assertCount(22, TestNumbers::pool(Scheme::FiPersonalIdentityCode));
    }

    /**
     * DVV states it issues individual numbers between 002 and 899 only, so the
     * 900-999 block is what makes a Finnish code safe to seed: one outside it
     * could be a living person's.
     */
    #[Test]
    public function itPoolsFinnishCodesOnlyFromTheUnissuedBlock(): void
    {
        $issuable = array_filter(
            TestNumbers::pool(Scheme::FiPersonalIdentityCode),
            static fn(string $code): bool => (int) substr($code, 7, 3) < 900,
        );

        $this->assertSame([], $issuable);
    }

    #[Test]
    public function itDrawsTheSameNumberForTheSameKey(): void
    {
        $this->assertSame(
            TestNumbers::draw(Scheme::SePersonalNumber, 'customer:no-email-charles'),
            TestNumbers::draw(Scheme::SePersonalNumber, 'customer:no-email-charles'),
        );
    }

    #[Test]
    public function itDrawsDifferentNumbersForDifferentKeys(): void
    {
        $this->assertNotSame(
            TestNumbers::draw(Scheme::SePersonalNumber, 'customer:no-email-charles'),
            TestNumbers::draw(Scheme::SePersonalNumber, 'deceased:margareta-svensson'),
        );
    }

    #[Test]
    public function itDrawsFromThePool(): void
    {
        $this->assertContains(
            TestNumbers::draw(Scheme::DkCprNumber, 'customer:erik-svensson'),
            TestNumbers::pool(Scheme::DkCprNumber),
        );
    }

    /**
     * Loud rather than empty: a scheme gains a pool by someone adding an
     * official published source for it, and silently returning nothing would
     * let a consumer seed a country it has no safe numbers for.
     */
    #[Test]
    public function itRefusesASchemeWithNoPool(): void
    {
        $this->expectException(OutOfRangeException::class);

        TestNumbers::pool(Scheme::NoNationalIdentityNumber);
    }

    /** @return array<string, array{Scheme}> */
    public static function pooledSchemes(): array
    {
        return [
            'swedish personal number'        => [Scheme::SePersonalNumber],
            'swedish coordination number'    => [Scheme::SeCoordinationNumber],
            'danish cpr number'              => [Scheme::DkCprNumber],
            'finnish personal identity code' => [Scheme::FiPersonalIdentityCode],
        ];
    }
}
