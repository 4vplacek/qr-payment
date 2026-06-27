<?php

declare(strict_types=1);

namespace Vplacek\QrPayment;

use DateTimeInterface;
use Vplacek\QrPayment\Exception\InvalidPaymentDataException;
use Vplacek\QrPayment\Support\Amount;
use Vplacek\QrPayment\Support\IbanValidator;

/**
 * Sdílený datový model platby s fluent API.
 *
 * Drží formát-agnostická data; mapování na konkrétní pole standardu řeší
 * jednotlivé serializery ({@see \Vplacek\QrPayment\Contract\PaymentSerializer}).
 */
final class PaymentData
{
    private ?string $iban = null;

    private ?string $bic = null;

    private ?Amount $amount = null;

    private string $currency = 'CZK';

    private ?string $recipientName = null;

    private ?string $message = null;

    private ?string $variableSymbol = null;

    private ?string $specificSymbol = null;

    private ?string $constantSymbol = null;

    private ?string $paymentReference = null;

    private ?string $paymentType = null;

    private bool $instantPayment = true;

    private ?string $purpose = null;

    private ?DateTimeInterface $dueDate = null;

    private bool $validateIban = true;

    public function setIban(string $iban): self
    {
        $normalized = IbanValidator::normalize($iban);

        if ($this->validateIban && !IbanValidator::isValid($normalized)) {
            throw new InvalidPaymentDataException(sprintf('Neplatný IBAN "%s".', $iban));
        }

        $this->iban = $normalized;

        return $this;
    }

    public function getIban(): ?string
    {
        return $this->iban;
    }

    public function setBic(string $bic): self
    {
        $this->bic = strtoupper(trim($bic));

        return $this;
    }

    public function getBic(): ?string
    {
        return $this->bic;
    }

    /**
     * @param string|int $amount dekadický string (`'250.00'`) nebo int v centech.
     *                           Nikdy float — žádné zaokrouhlování.
     */
    public function setAmount(string|int $amount): self
    {
        $this->amount = Amount::from($amount);

        return $this;
    }

    public function getAmount(): ?Amount
    {
        return $this->amount;
    }

    public function setCurrency(string $currency): self
    {
        $currency = strtoupper(trim($currency));

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidPaymentDataException(sprintf('Neplatný kód měny "%s" (očekáván ISO 4217, 3 písmena).', $currency));
        }

        $this->currency = $currency;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setRecipientName(string $name): self
    {
        $this->recipientName = $name;

        return $this;
    }

    public function getRecipientName(): ?string
    {
        return $this->recipientName;
    }

    public function setMessage(string $message): self
    {
        $this->message = $message;

        return $this;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setVariableSymbol(string $symbol): self
    {
        $this->variableSymbol = $this->assertNumericSymbol($symbol, 'variabilní', 10);

        return $this;
    }

    public function getVariableSymbol(): ?string
    {
        return $this->variableSymbol;
    }

    public function setSpecificSymbol(string $symbol): self
    {
        $this->specificSymbol = $this->assertNumericSymbol($symbol, 'specifický', 10);

        return $this;
    }

    public function getSpecificSymbol(): ?string
    {
        return $this->specificSymbol;
    }

    public function setConstantSymbol(string $symbol): self
    {
        $this->constantSymbol = $this->assertNumericSymbol($symbol, 'konstantní', 4);

        return $this;
    }

    public function getConstantSymbol(): ?string
    {
        return $this->constantSymbol;
    }

    public function setPaymentReference(string $reference): self
    {
        $this->paymentReference = $reference;

        return $this;
    }

    public function getPaymentReference(): ?string
    {
        return $this->paymentReference;
    }

    /**
     * Nízkoúrovňové nastavení SPAYD pole `PT` (payment type, max 3 znaky).
     * Přepíše {@see setInstantPayment()}. Pro běžnou okamžitou platbu stačí
     * ponechat default — viz {@see setInstantPayment()}.
     */
    public function setPaymentType(string $type): self
    {
        $this->paymentType = $type;

        return $this;
    }

    public function getPaymentType(): ?string
    {
        return $this->paymentType;
    }

    /**
     * Okamžitá platba (SPAYD `PT:IP`). **Defaultně zapnuto** — dnes běžnější
     * než zadávat datum splatnosti. Banka ji provede, pokud to umožňuje.
     *
     * Ovlivní jen SPAYD (CZ); Payment Link ani EPC takové pole nemají.
     */
    public function setInstantPayment(bool $instant = true): self
    {
        $this->instantPayment = $instant;

        return $this;
    }

    public function isInstantPayment(): bool
    {
        return $this->instantPayment;
    }

    /**
     * Vrátí efektivní hodnotu SPAYD `PT`: explicitní {@see setPaymentType()}
     * má přednost, jinak `IP` při zapnuté okamžité platbě, jinak null.
     */
    public function getEffectivePaymentType(): ?string
    {
        if ($this->paymentType !== null) {
            return $this->paymentType;
        }

        return $this->instantPayment ? 'IP' : null;
    }

    /**
     * SEPA purpose kód pro EPC QR / GiroCode (řádek 9, max 4 znaky).
     * Pozor: nesouvisí se SPAYD `PT` ani s okamžitou platbou.
     */
    public function setPurpose(string $purpose): self
    {
        $this->purpose = $purpose;

        return $this;
    }

    public function getPurpose(): ?string
    {
        return $this->purpose;
    }

    public function setDueDate(DateTimeInterface $dueDate): self
    {
        $this->dueDate = $dueDate;

        return $this;
    }

    public function getDueDate(): ?DateTimeInterface
    {
        return $this->dueDate;
    }

    /**
     * Zapne/vypne validaci IBAN (formát + mod-97). Default zapnuto.
     * Ovlivní následující volání {@see setIban()}.
     */
    public function setValidateIban(bool $validate): self
    {
        $this->validateIban = $validate;

        return $this;
    }

    /**
     * Symbol smí obsahovat jen číslice a nesmí přesáhnout daný počet číslic.
     * Přijímá string (pozor: pro PHP 8 nesmí padat na strlen(int)).
     *
     * @throws InvalidPaymentDataException
     */
    private function assertNumericSymbol(string $symbol, string $label, int $maxLength): string
    {
        if (preg_match('/^\d{1,' . $maxLength . '}$/', $symbol) !== 1) {
            throw new InvalidPaymentDataException(sprintf(
                '%s symbol "%s" musí obsahovat 1–%d číslic.',
                ucfirst($label),
                $symbol,
                $maxLength,
            ));
        }

        return $symbol;
    }
}
