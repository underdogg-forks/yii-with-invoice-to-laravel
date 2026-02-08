<?php

namespace App\Services;

use App\Repositories\PaymentPeppolRepository;
use App\DTOs\PaymentPeppolDTO;
use App\Models\PaymentPeppol;

class PaymentPeppolService
{
    public function __construct(
        private PaymentPeppolRepository $repository
    ) {}

    public function getById(int $id): ?PaymentPeppol
    {
        return $this->repository->find($id);
    }

    /**
     * @psalm-return \Illuminate\Database\Eloquent\Collection<array-key, \Illuminate\Database\Eloquent\Model>
     */
    public function getByInvoiceId(int $invId): \Illuminate\Database\Eloquent\Collection
    {
        return $this->repository->findByInvoiceId($invId);
    }

    /**
     * @psalm-return \Illuminate\Database\Eloquent\Collection<array-key, \Illuminate\Database\Eloquent\Model>
     */
    public function getAll(): \Illuminate\Database\Eloquent\Collection
    {
        return $this->repository->all();
    }

    public function create(PaymentPeppolDTO $dto): PaymentPeppol
    {
        $data = $dto->toArray();
        unset($data['id']);
        
        // Set auto_reference to current timestamp if not set
        if (!isset($data['auto_reference']) || $data['auto_reference'] === null) {
            $data['auto_reference'] = time();
        }
        
        return $this->repository->create($data);
    }

    public function update(int $id, PaymentPeppolDTO $dto): bool
    {
        $paymentPeppol = $this->repository->find($id);
        
        if (!$paymentPeppol) {
            return false;
        }

        $data = $dto->toArray();
        unset($data['id']);
        
        return $this->repository->update($paymentPeppol, $data);
    }

    public function delete(int $id): bool|null
    {
        $paymentPeppol = $this->repository->find($id);
        
        if (!$paymentPeppol) {
            return false;
        }

        return $this->repository->delete($paymentPeppol);
    }
}
