<?php

declare(strict_types=1);

namespace App\Features\Members\Services;

use App\Features\ActivityLogs\Services\ActivityLogService;
use App\Features\Members\DTOs\AddressData;
use App\Features\Members\DTOs\BeneficiaryData;
use App\Features\Members\DTOs\ContactData;
use App\Features\Members\DTOs\EducationData;
use App\Features\Members\DTOs\LivelihoodData;
use App\Features\Members\DTOs\MemberRegistrationData;
use App\Features\Members\DTOs\MembershipData;
use App\Features\Members\DTOs\PersonalData;
use App\Features\Members\Repositories\MemberRepository;
use App\Features\Members\Support\RegistrationSession;
use App\Features\Members\Support\RegistrationWorkflow;
use App\Foundation\Session;

final class RegistrationService
{
    public function __construct(
        private readonly RegistrationSession $session,
        private readonly MemberRepository $members,
        private readonly ActivityLogService $activityLog,
        private readonly Session $userSession,
        private readonly MemberInputValidator $validator,
    ) {}

    /**
     * Save one wizard step and return the next step.
     *
     * @param array<string, mixed> $data
     */
    public function saveStep(
        string $step,
        array $data,
    ): ?string {
        // Refresh the duplicate-email warning whenever the contact step is submitted.
        if ($step === 'contact') {
            $this->userSession->forget(
                'member_registration_email_warning',
            );

            // Accept surrounding whitespace, but store a clean address.
            // Preserve the user's letter casing; comparisons are case-insensitive.
            $data['email_address'] = trim(
                (string) ($data['email_address'] ?? ''),
            );
        }

        // Preserve the submitted values even when validation fails so the
        // wizard can re-render the current step without losing user input.
        $this->session->putStep(
            $step,
            $data,
        );

        $validationError = $this->validator->validationErrorForStep(
            $step,
            $data,
        );

        if ($validationError !== null) {
            $this->userSession->put(
                'member_registration_error',
                $validationError,
            );

            return null;
        }

        $this->userSession->forget('member_registration_error');

        if ($step === 'contact') {
            $email = trim((string) ($data['email_address'] ?? ''));

            if (
                $email !== ''
                && $this->members->hasEmailAddressInUse($email)
            ) {
                $this->userSession->put(
                    'member_registration_email_warning',
                    'This email address is already associated with another member. Please verify that it is correct before continuing.',
                );
            }
        }

        $this->session->markStep(
            $step,
            'completed',
        );

        return RegistrationWorkflow::next(
            $step,
        );
    }

    /**
     * Return all registration data currently stored
     * in the registration session.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->session->all();
    }

    /**
     * Return one registration step.
     *
     * @return array<string, mixed>
     */
    public function step(
        string $step,
    ): array {
        return $this->session->getStep(
            $step,
        );
    }

    /**
     * Return the furthest step explicitly completed in this
     * registration session.
     */
    public function markStepReached(string $step): void
    {
        $this->session->markStepReached($step);
    }

    public function highestReachedStepIndex(): int
    {
        return $this->session->highestReachedStepIndex();
    }

    public function highestCompletedStepIndex(): int
    {
        return $this->session->highestCompletedStepIndex();
    }

    /**
     * Return and clear the latest registration validation message.
     */
    public function consumeValidationError(): ?string
    {
        $message = $this->userSession->get(
            'member_registration_error',
        );

        $this->userSession->forget(
            'member_registration_error',
        );

        return $message !== null
            ? (string) $message
            : null;
    }

    /**
     * Read the duplicate-email warning without clearing it.
     *
     * The warning remains visible while the user navigates between wizard steps.
     */
    public function getEmailWarning(): ?string
    {
        $warning = $this->userSession->get(
            'member_registration_email_warning',
        );

        return is_string($warning) ? $warning : null;
    }

    /**
     * Return and clear the latest duplicate-email warning.
     * Retained for callers that explicitly need one-time consumption.
     */
    public function consumeEmailWarning(): ?string
    {
        $warning = $this->userSession->get(
            'member_registration_email_warning',
        );

        $this->userSession->forget(
            'member_registration_email_warning',
        );

        return is_string($warning) ? $warning : null;
    }

    /**
     * Complete the registration.
     *
     * The controller provides the generated member number.
     * The repository persists the complete registration
     * in one transaction.
     */
    public function register(
        string $status = 'Pending',
        ?string $idempotencyKey = null,
    ): array {
        if ($idempotencyKey !== null) {
            $existing = $this->members->findRegistrationByIdempotencyKey($idempotencyKey);

            if ($existing !== null) {
                $this->clear();

                return $existing;
            }
        }

        $registration = $this->buildRegistrationData();
        $this->validator->validateRegistration($registration);

        $userId = $this->userSession->get('user_id');

        $userId = $userId !== null
            ? (int) $userId
            : null;

        $result = $this->members->create(
            $registration,
            $status,
            $idempotencyKey,
            function (int $memberId, string $memberNumber) use (
                $registration,
                $status,
                $userId,
            ): void {
                $this->activityLog->record(
                    userId: $userId,
                    action: 'MEMBER_CREATED',
                    description: sprintf(
                        'Member #%s was registered with status %s.',
                        $memberNumber,
                        $status,
                    ),
                    subjectType: 'Member',
                    subjectId: $memberId,
                    ipAddress: $_SERVER['REMOTE_ADDR'] ?? null,
                );

                foreach ($registration->beneficiaries as $beneficiary) {
                    $this->activityLog->record(
                        userId: $userId,
                        action: 'MEMBER_BENEFICIARY_ADDED',
                        description: sprintf(
                            'Beneficiary "%s" was added to Member #%s.',
                            $this->beneficiaryName($beneficiary),
                            $memberNumber,
                        ),
                        subjectType: 'Member',
                        subjectId: $memberId,
                        ipAddress: $_SERVER['REMOTE_ADDR'] ?? null,
                    );
                }
            },
        );

        $memberId = (int) $result['id'];
        $memberNumber = (string) $result['member_number'];

        // Clear the wizard state for both a newly committed registration and
        // a concurrent request that resolves to the already-created member.
        $this->clear();

        if (($result['replayed'] ?? false) === true) {
            return [
                'id' => $memberId,
                'member_number' => $memberNumber,
                'replayed' => true,
            ];
        }

        return [
            'id' => $memberId,
            'member_number' => $memberNumber,
        ];
    }

    /**
     * @param BeneficiaryData $beneficiary
     */
    private function beneficiaryName(
        BeneficiaryData $beneficiary,
    ): string {
        $name = trim(
            implode(
                ' ',
                array_filter([
                    $beneficiary->firstName,
                    $beneficiary->middleName,
                    $beneficiary->lastName,
                    $beneficiary->suffix,
                ]),
            ),
        );

        return $name !== '' ? $name : 'Unnamed beneficiary';
    }

    /**
     * Clear all registration data from the session.
     */
    public function clear(): void
    {
        $this->session->clear();
        $this->userSession->forget('member_registration_email_warning');
    }

    /**
     * Convert the session arrays into strongly typed DTOs.
     */
    private function buildRegistrationData(): MemberRegistrationData
    {
        $data = $this->session->all();

        $beneficiaries = array_map(
            static function (array $beneficiary): BeneficiaryData {
                return BeneficiaryData::fromArray(
                    $beneficiary,
                );
            },
            $data['beneficiaries'] ?? [],
        );

        return new MemberRegistrationData(
            membership: MembershipData::fromArray(
                $data['membership'] ?? [],
            ),

            personal: PersonalData::fromArray(
                $data['personal'] ?? [],
            ),

            contact: ContactData::fromArray(
                $data['contact'] ?? [],
            ),

            address: AddressData::fromArray(
                $data['address'] ?? [],
            ),

            livelihood: LivelihoodData::fromArray(
                $data['livelihood'] ?? [],
            ),

            education: EducationData::fromArray(
                $data['education'] ?? [],
            ),

            beneficiaries: $beneficiaries,
        );
    }
}
