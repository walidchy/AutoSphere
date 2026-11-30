<?php

namespace App\Services;

interface CardGateway
{
    public function mode(): ?string;

    public function createCheckout(object $checkout, string $bookingReference): array;

    public function createRefund(object $refund, object $checkout): array;

    public function closeCheckout(object $checkout): array;
}
