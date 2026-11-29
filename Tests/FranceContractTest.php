<?php

namespace Omnistate\France\Tests;

use Omnistate\France\France;
use Omnistate\Model\LegalForm;
use Omnistate\Model\ObligationQuery;
use Omnistate\Model\Period;
use Omnistate\Testing\RegistryContractTests;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * omnistate's conformance suite on France. It asks no service: the HTTP
 * client the suite hands it is never used (the suite checks that no
 * request is made), and there are no recorded answers.
 */
final class FranceContractTest extends TestCase
{
    use RegistryContractTests;

    protected function registry(HttpClientInterface $http): object
    {
        return new France();
    }

    protected function recordedAnswers(): array
    {
        return [];
    }

    protected function obligationQuery(): ObligationQuery
    {
        return new ObligationQuery(
            legalForm: new LegalForm('6540'),
            createdOn: new \DateTimeImmutable('2015-06-01'),
            within: Period::between(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-12-31')),
            ownsProperty: true,
            options: ['unfurnished_homes_only' => true],
        );
    }
}
