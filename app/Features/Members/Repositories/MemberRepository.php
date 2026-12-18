<?php

declare(strict_types=1);

namespace App\Features\Members\Repositories;

use App\Features\Members\DTOs\MemberRegistrationData;
use App\Foundation\Repository;
use PDO;
use PDOException;
use Throwable;

final class MemberRepository extends Repository
{
    /**
     * Retrieve a paginated list of members.
     *
     * Search fields:
     * - Member number
     * - First name
     * - Middle name
     * - Last name
     * - Full name
     * - Mobile number
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(
        string $search = '',
        string $status = '',
        int $limit = 25,
        int $offset = 0,
    ): array {
        $pdo = $this->connection();

        $limit = max(1, $limit);
        $offset = max(0, $offset);

        $sql = "
        SELECT
            m.id,
            m.member_number,
            m.membership_date,
            m.membership_type,
            m.status,

            CONCAT_WS(
                ' ',
                mp.first_name,
                NULLIF(mp.middle_name, ''),
                mp.last_name,
                NULLIF(mp.suffix, '')
            ) AS full_name,

            mc.mobile_number

        FROM members AS m

        LEFT JOIN member_profiles AS mp
            ON mp.member_id = m.id

        LEFT JOIN member_contacts AS mc
            ON mc.member_id = m.id
    ";

        $parameters = [];
        $conditions = [];

        $search = trim($search);
        $status = trim($status);

        if ($search !== '') {
            $conditions[] = "(
                m.member_number LIKE :search_member_number
                OR mp.first_name LIKE :search_first_name
                OR mp.middle_name LIKE :search_middle_name
                OR mp.last_name LIKE :search_last_name
                OR CONCAT_WS(
                    ' ',
                    mp.first_name,
                    NULLIF(mp.middle_name, ''),
                    mp.last_name,
                    NULLIF(mp.suffix, '')
                ) LIKE :search_full_name
                OR mc.mobile_number LIKE :search_mobile
            )";

            $searchValue = '%' . $search . '%';

            $parameters = [
                'search_member_number' => $searchValue,
                'search_first_name' => $searchValue,
                'search_middle_name' => $searchValue,
                'search_last_name' => $searchValue,
                'search_full_name' => $searchValue,
                'search_mobile' => $searchValue,
            ];
        }

        if ($status !== '') {
            $conditions[] = "m.status = :status";
            $parameters['status'] = $status;
        }

        if ($conditions !== []) {
            $sql .= "
            WHERE " . implode("
                AND ", $conditions);
        }

        $sql .= "
        ORDER BY m.member_number ASC
        LIMIT :limit
        OFFSET :offset
    ";

        $statement = $pdo->prepare($sql);

        foreach ($parameters as $key => $value) {
            $statement->bindValue(
                ':' . $key,
                $value,
                PDO::PARAM_STR,
            );
        }

        $statement->bindValue(
            ':limit',
            $limit,
            PDO::PARAM_INT,
        );

        $statement->bindValue(
            ':offset',
            $offset,
            PDO::PARAM_INT,
        );

        $statement->execute();

        return $statement->fetchAll(
            PDO::FETCH_ASSOC,
        );
    }

    /**
     * Return the total number of members matching a search query.
     */
    public function count(
        string $search = '',
        string $status = '',
    ): int {
        $pdo = $this->connection();

        $sql = "
        SELECT COUNT(*)

        FROM members AS m

        LEFT JOIN member_profiles AS mp
            ON mp.member_id = m.id

        LEFT JOIN member_contacts AS mc
            ON mc.member_id = m.id
    ";

        $parameters = [];
        $conditions = [];

        $search = trim($search);
        $status = trim($status);

        if ($search !== '') {
            $conditions[] = "(
                m.member_number LIKE :search_member_number
                OR mp.first_name LIKE :search_first_name
                OR mp.middle_name LIKE :search_middle_name
                OR mp.last_name LIKE :search_last_name
                OR CONCAT_WS(
                    ' ',
                    mp.first_name,
                    NULLIF(mp.middle_name, ''),
                    mp.last_name,
                    NULLIF(mp.suffix, '')
                ) LIKE :search_full_name
                OR mc.mobile_number LIKE :search_mobile
            )";

            $searchValue = '%' . $search . '%';

            $parameters = [
                'search_member_number' => $searchValue,
                'search_first_name' => $searchValue,
                'search_middle_name' => $searchValue,
                'search_last_name' => $searchValue,
                'search_full_name' => $searchValue,
                'search_mobile' => $searchValue,
            ];
        }

        if ($status !== '') {
            $conditions[] = "m.status = :status";
            $parameters['status'] = $status;
        }

        if ($conditions !== []) {
            $sql .= "
            WHERE " . implode("
                AND ", $conditions);
        }

        $statement = $pdo->prepare($sql);

        $statement->execute($parameters);

        return (int) $statement->fetchColumn();
    }

    /**
     * Return the next member number that would be allocated.
     *
     * This is a preview only. The number is allocated atomically
     * when the member is actually created.
     */
    public function nextMemberNumberPreview(): string
    {
        $statement = $this->connection()->query(
            '
            SELECT next_number
            FROM member_number_sequences
            WHERE id = 1
            LIMIT 1
            '
        );

        $nextNumber = $statement->fetchColumn();

        if ($nextNumber === false || $nextNumber === null) {
            throw new \RuntimeException(
                'Member number sequence is not initialized.'
            );
        }

        $nextNumber = (int) $nextNumber;

        if ($nextNumber > 9999) {
            throw new \RuntimeException(
                'Member number limit of 9999 has been reached.'
            );
        }

        return str_pad(
            (string) $nextNumber,
            4,
            '0',
            STR_PAD_LEFT,
        );
    }

    /**
     * Atomically allocate the next member number.
     *
     * The sequence row is locked for the duration of the caller's
     * transaction.
     */
    private function allocateMemberNumber(PDO $pdo): string
    {
        $statement = $pdo->query(
            '
            SELECT next_number
            FROM member_number_sequences
            WHERE id = 1
            FOR UPDATE
            '
        );

        $nextNumber = $statement->fetchColumn();

        if ($nextNumber === false || $nextNumber === null) {
            throw new \RuntimeException(
                'Member number sequence is not initialized.'
            );
        }

        $nextNumber = (int) $nextNumber;

        if ($nextNumber > 9999) {
            throw new \RuntimeException(
                'Member number limit of 9999 has been reached.'
            );
        }

        $update = $pdo->prepare(
            '
            UPDATE member_number_sequences
            SET next_number = :next_number
            WHERE id = 1
            '
        );

        $update->execute([
            'next_number' => $nextNumber + 1,
        ]);

        return str_pad(
            (string) $nextNumber,
            4,
            '0',
            STR_PAD_LEFT,
        );
    }

    /**
     * Return the member result already associated with a registration token.
     *
     * @return array{id:int, member_number:string, replayed:true}|null
     */
    public function findRegistrationByIdempotencyKey(string $idempotencyKey): ?array
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $idempotencyKey)) {
            return null;
        }

        $statement = $this->connection()->prepare(
            'SELECT m.id, m.member_number
             FROM member_registration_requests r
             INNER JOIN members m ON m.id = r.member_id
             WHERE r.idempotency_key = :token AND r.member_id IS NOT NULL'
        );
        $statement->execute(['token' => $idempotencyKey]);
        $result = $statement->fetch(PDO::FETCH_ASSOC);

        if (! is_array($result)) {
            return null;
        }

        return [
            'id' => (int) $result['id'],
            'member_number' => (string) $result['member_number'],
            'replayed' => true,
        ];
    }

    /**
     * Persist a complete member registration.
     *
     * Every related record is created inside the same
     * database transaction.
     */
    public function create(
        MemberRegistrationData $registration,
        string $status = 'Pending',
        ?string $idempotencyKey = null,
        ?callable $beforeCommit = null,
    ): array {
        if ($idempotencyKey !== null && ! preg_match('/^[a-f0-9]{64}$/', $idempotencyKey)) {
            throw new \InvalidArgumentException('Invalid registration submission token.');
        }

        $pdo = $this->connection();

        $pdo->beginTransaction();

        try {
            // The unique token is claimed inside the same transaction as the
            // member records. Concurrent replays wait for the first transaction.
            if ($idempotencyKey !== null) {
                $claim = $pdo->prepare(
                    'INSERT INTO member_registration_requests (idempotency_key, member_id) VALUES (:token, NULL)'
                );
                $claim->execute(['token' => $idempotencyKey]);
            }

            $memberNumber =
                $this->allocateMemberNumber($pdo);
            /*
             |--------------------------------------------------------------------------
             | Member
             |--------------------------------------------------------------------------
             */

            $statement = $pdo->prepare(
                "
                INSERT INTO members
                (
                    member_number,
                    membership_date,
                    membership_type,
                    status
                )
                VALUES
                (
                    :member_number,
                    :membership_date,
                    :membership_type,
                    :status
                )
                "
            );

            $statement->execute([
                'member_number' => $memberNumber,
                'membership_date' =>
                $registration->membership->membershipDate,
                'membership_type' =>
                $registration->membership->membershipType,
                'status' => $status,
            ]);

            $memberId = (int) $pdo->lastInsertId();

            /*
             |--------------------------------------------------------------------------
             | Personal Profile
             |--------------------------------------------------------------------------
             */

            $statement = $pdo->prepare(
                "
                INSERT INTO member_profiles
                (
                    member_id,
                    first_name,
                    middle_name,
                    last_name,
                    suffix,
                    birth_date,
                    birth_place,
                    sex,
                    civil_status
                )
                VALUES
                (
                    :member_id,
                    :first_name,
                    :middle_name,
                    :last_name,
                    :suffix,
                    :birth_date,
                    :birth_place,
                    :sex,
                    :civil_status
                )
                "
            );

            $statement->execute([
                'member_id' => $memberId,
                'first_name' =>
                $registration->personal->firstName,
                'middle_name' =>
                $this->nullable(
                    $registration->personal->middleName
                ),
                'last_name' =>
                $registration->personal->lastName,
                'suffix' =>
                $this->nullable(
                    $registration->personal->suffix
                ),
                'birth_date' =>
                $this->nullable(
                    $registration->personal->birthDate
                ),
                'birth_place' =>
                $this->nullable(
                    $registration->personal->birthPlace
                ),
                'sex' =>
                $this->nullable(
                    $registration->personal->sex
                ),
                'civil_status' =>
                $this->nullable(
                    $registration->personal->civilStatus
                ),
            ]);

            /*
             |--------------------------------------------------------------------------
             | Contact
             |--------------------------------------------------------------------------
             */

            $statement = $pdo->prepare(
                "
                INSERT INTO member_contacts
                (
                    member_id,
                    mobile_number,
                    telephone_number,
                    email_address
                )
                VALUES
                (
                    :member_id,
                    :mobile_number,
                    :telephone_number,
                    :email_address
                )
                "
            );

            $statement->execute([
                'member_id' => $memberId,
                'mobile_number' =>
                $this->nullable(
                    $registration->contact->mobileNumber
                ),
                'telephone_number' =>
                $this->nullable(
                    $registration->contact->telephoneNumber
                ),
                'email_address' =>
                $this->nullable(
                    $registration->contact->emailAddress
                ),
            ]);

            /*
             |--------------------------------------------------------------------------
             | Address
             |--------------------------------------------------------------------------
             */

            $statement = $pdo->prepare(
                "
                INSERT INTO member_addresses
                (
                    member_id,
                    house_number,
                    street,
                    barangay,
                    city,
                    province,
                    zip_code
                )
                VALUES
                (
                    :member_id,
                    :house_number,
                    :street,
                    :barangay,
                    :city,
                    :province,
                    :zip_code
                )
                "
            );

            $statement->execute([
                'member_id' => $memberId,
                'house_number' =>
                $this->nullable(
                    $registration->address->houseNumber
                ),
                'street' =>
                $registration->address->street,
                'barangay' =>
                $registration->address->barangay,
                'city' =>
                $registration->address->city,
                'province' =>
                $registration->address->province,
                'zip_code' =>
                $registration->address->zipCode,
            ]);

            /*
             |--------------------------------------------------------------------------
             | Livelihood
             |--------------------------------------------------------------------------
             */

            $statement = $pdo->prepare(
                "
                INSERT INTO member_livelihoods
                (
                    member_id,
                    employment_status,
                    occupation,
                    employer,
                    monthly_income
                )
                VALUES
                (
                    :member_id,
                    :employment_status,
                    :occupation,
                    :employer,
                    :monthly_income
                )
                "
            );

            $statement->execute([
                'member_id' => $memberId,
                'employment_status' =>
                $this->nullable(
                    $registration->livelihood->livelihoodType
                ),
                'occupation' =>
                $this->nullable(
                    $registration->livelihood->occupation
                ),
                'employer' =>
                $this->nullable(
                    $registration->livelihood->employer
                ),
                'monthly_income' =>
                $this->nullable(
                    $registration->livelihood->monthlyIncome
                ),
            ]);

            /*
             |--------------------------------------------------------------------------
             | Education
             |--------------------------------------------------------------------------
             */

            $statement = $pdo->prepare(
                "
                INSERT INTO member_educations
                (
                    member_id,
                    highest_educational_attainment,
                    school_name,
                    graduation_year
                )
                VALUES
                (
                    :member_id,
                    :highest_educational_attainment,
                    :school_name,
                    :graduation_year
                )
                "
            );

            $statement->execute([
                'member_id' => $memberId,
                'highest_educational_attainment' =>
                $this->nullable(
                    $registration
                        ->education
                        ->highestEducationalAttainment
                ),

                'school_name' =>
                $this->nullable(
                    $registration
                        ->education
                        ->schoolName
                ),

                'graduation_year' =>
                $registration
                    ->education
                    ->graduationYear,
            ]);

            /*
             |--------------------------------------------------------------------------
             | Beneficiaries
             |--------------------------------------------------------------------------
             */

            if ($registration->beneficiaries !== []) {
                $statement = $pdo->prepare(
                    "
                    INSERT INTO member_beneficiaries
                    (
                        member_id,
                        first_name,
                        middle_name,
                        last_name,
                        suffix,
                        relationship,
                        birth_date
                    )
                    VALUES
                    (
                        :member_id,
                        :first_name,
                        :middle_name,
                        :last_name,
                        :suffix,
                        :relationship,
                        :birth_date
                    )
                    "
                );

                foreach ($registration->beneficiaries as $beneficiary) {
                    $statement->execute([
                        'member_id' => $memberId,
                        'first_name' =>
                        $beneficiary->firstName,
                        'middle_name' =>
                        $this->nullable(
                            $beneficiary->middleName
                        ),
                        'last_name' =>
                        $beneficiary->lastName,
                        'suffix' =>
                        $this->nullable(
                            $beneficiary->suffix
                        ),
                        'relationship' =>
                        $beneficiary->relationship,
                        'birth_date' =>
                        $this->nullable(
                            $beneficiary->birthDate
                        ),
                    ]);
                }
            }

            if ($idempotencyKey !== null) {
                $complete = $pdo->prepare(
                    'UPDATE member_registration_requests SET member_id = :member_id WHERE idempotency_key = :token'
                );
                $complete->execute([
                    'member_id' => $memberId,
                    'token' => $idempotencyKey,
                ]);
            }

            // Keep dependent writes (such as activity logs) inside the same
            // transaction so a failure cannot leave a partially completed
            // registration behind.
            if ($beforeCommit !== null) {
                $beforeCommit($memberId, $memberNumber);
            }

            $pdo->commit();

            return [
                'id' => $memberId,
                'member_number' => $memberNumber,
            ];
        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // A duplicate-key error may mean another request already committed
            // this token. Return its result only when the token is present.
            if ($idempotencyKey !== null && $exception instanceof PDOException) {
                $existing = $pdo->prepare(
                    'SELECT m.id, m.member_number
                     FROM member_registration_requests r
                     INNER JOIN members m ON m.id = r.member_id
                     WHERE r.idempotency_key = :token AND r.member_id IS NOT NULL'
                );
                $existing->execute(['token' => $idempotencyKey]);
                $result = $existing->fetch(PDO::FETCH_ASSOC);

                if (is_array($result)) {
                    return [
                        'id' => (int) $result['id'],
                        'member_number' => (string) $result['member_number'],
                        'replayed' => true,
                    ];
                }
            }

            throw $exception;
        }
    }

    /**
     * Convert empty strings to NULL for nullable database columns.
     */
    private function nullable(string $value): ?string
    {
        $value = trim($value);

        return $value === ''
            ? null
            : $value;
    }

    /**
     * Update the status of an existing member.
     */
    public function updateStatus(
        int $memberId,
        string $status,
    ): void {
        $statement = $this->connection()->prepare(
            "
            UPDATE members
            SET status = :status
            WHERE id = :id
            "
        );

        $statement->execute([
            'status' => $status,
            'id' => $memberId,
        ]);
    }

    /**
     * Update a complete existing member profile.
     *
     * Every related record is updated inside the same
     * database transaction.
     */
    public function update(
        int $memberId,
        MemberRegistrationData $registration,
    ): void {
        $pdo = $this->connection();

        $pdo->beginTransaction();

        try {
            /*
        |--------------------------------------------------------------------------
        | Member
        |--------------------------------------------------------------------------
        */

            $statement = $pdo->prepare(
                "
            UPDATE members
            SET
                membership_date = :membership_date,
                membership_type = :membership_type
            WHERE id = :id
            "
            );

            $statement->execute([
                'membership_date' =>
                $registration->membership->membershipDate,

                'membership_type' =>
                $registration->membership->membershipType,

                'id' => $memberId,
            ]);

            /*
        |--------------------------------------------------------------------------
        | Personal Profile
        |--------------------------------------------------------------------------
        */

            $statement = $pdo->prepare(
                "
            UPDATE member_profiles
            SET
                first_name = :first_name,
                middle_name = :middle_name,
                last_name = :last_name,
                suffix = :suffix,
                birth_date = :birth_date,
                birth_place = :birth_place,
                sex = :sex,
                civil_status = :civil_status
            WHERE member_id = :member_id
            "
            );

            $statement->execute([
                'first_name' =>
                $registration->personal->firstName,

                'middle_name' =>
                $this->nullable(
                    $registration->personal->middleName
                ),

                'last_name' =>
                $registration->personal->lastName,

                'suffix' =>
                $this->nullable(
                    $registration->personal->suffix
                ),

                'birth_date' =>
                $this->nullable(
                    $registration->personal->birthDate
                ),

                'birth_place' =>
                $this->nullable(
                    $registration->personal->birthPlace
                ),

                'sex' =>
                $this->nullable(
                    $registration->personal->sex
                ),

                'civil_status' =>
                $this->nullable(
                    $registration->personal->civilStatus
                ),


                'member_id' => $memberId,
            ]);

            /*
        |--------------------------------------------------------------------------
        | Contact
        |--------------------------------------------------------------------------
        */

            $statement = $pdo->prepare(
                "
            UPDATE member_contacts
            SET
                mobile_number = :mobile_number,
                telephone_number = :telephone_number,
                email_address = :email_address
            WHERE member_id = :member_id
            "
            );

            $statement->execute([
                'mobile_number' =>
                $this->nullable(
                    $registration->contact->mobileNumber
                ),

                'telephone_number' =>
                $this->nullable(
                    $registration->contact->telephoneNumber
                ),

                'email_address' =>
                $this->nullable(
                    $registration->contact->emailAddress
                ),

                'member_id' => $memberId,
            ]);

            /*
        |--------------------------------------------------------------------------
        | Address
        |--------------------------------------------------------------------------
        */

            $statement = $pdo->prepare(
                "
            UPDATE member_addresses
            SET
                house_number = :house_number,
                street = :street,
                barangay = :barangay,
                city = :city,
                province = :province,
                zip_code = :zip_code
            WHERE member_id = :member_id
            "
            );

            $statement->execute([
                'house_number' =>
                $this->nullable(
                    $registration->address->houseNumber
                ),

                'street' =>
                $registration->address->street,

                'barangay' =>
                $registration->address->barangay,

                'city' =>
                $registration->address->city,

                'province' =>
                $registration->address->province,

                'zip_code' =>
                $registration->address->zipCode,

                'member_id' => $memberId,
            ]);

            /*
        |--------------------------------------------------------------------------
        | Livelihood
        |--------------------------------------------------------------------------
        */

            $statement = $pdo->prepare(
                "
            UPDATE member_livelihoods
            SET
                employment_status = :employment_status,
                occupation = :occupation,
                employer = :employer,
                monthly_income = :monthly_income
            WHERE member_id = :member_id
            "
            );

            $statement->execute([
                'employment_status' =>
                $this->nullable(
                    $registration->livelihood->livelihoodType
                ),

                'occupation' =>
                $this->nullable(
                    $registration->livelihood->occupation
                ),

                'employer' =>
                $this->nullable(
                    $registration->livelihood->employer
                ),

                'monthly_income' =>
                $this->nullable(
                    $registration->livelihood->monthlyIncome
                ),

                'member_id' => $memberId,
            ]);

            /*
        |--------------------------------------------------------------------------
        | Education
        |--------------------------------------------------------------------------
        */

            $statement = $pdo->prepare(
                "
            UPDATE member_educations
            SET
                highest_educational_attainment =
                    :highest_educational_attainment,
                school_name =
                    :school_name,
                graduation_year =
                    :graduation_year
            WHERE member_id = :member_id
            "
            );

            $statement->execute([
                'highest_educational_attainment' =>
                $this->nullable(
                    $registration
                        ->education
                        ->highestEducationalAttainment
                ),

                'school_name' =>
                $this->nullable(
                    $registration
                        ->education
                        ->schoolName
                ),

                'graduation_year' =>
                $registration
                    ->education
                    ->graduationYear,

                'member_id' => $memberId,
            ]);

            /*
        |--------------------------------------------------------------------------
        | Beneficiaries
        |--------------------------------------------------------------------------
        |
        | Beneficiaries are treated as a complete collection.
        | We remove the old collection and insert the current one.
        |
        */

            $statement = $pdo->prepare(
                "
            DELETE FROM member_beneficiaries
            WHERE member_id = :member_id
            "
            );

            $statement->execute([
                'member_id' => $memberId,
            ]);

            if ($registration->beneficiaries !== []) {
                $statement = $pdo->prepare(
                    "
                INSERT INTO member_beneficiaries
                (
                    member_id,
                    first_name,
                    middle_name,
                    last_name,
                    suffix,
                    relationship,
                    birth_date
                )
                VALUES
                (
                    :member_id,
                    :first_name,
                    :middle_name,
                    :last_name,
                    :suffix,
                    :relationship,
                    :birth_date
                )
                "
                );

                foreach ($registration->beneficiaries as $beneficiary) {
                    $statement->execute([
                        'member_id' => $memberId,

                        'first_name' =>
                        $beneficiary->firstName,

                        'middle_name' =>
                        $this->nullable(
                            $beneficiary->middleName
                        ),

                        'last_name' =>
                        $beneficiary->lastName,

                        'suffix' =>
                        $this->nullable(
                            $beneficiary->suffix
                        ),

                        'relationship' =>
                        $beneficiary->relationship,

                        'birth_date' =>
                        $this->nullable(
                            $beneficiary->birthDate
                        ),
                    ]);
                }
            }

            $pdo->commit();
        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Retrieve a complete member profile by ID.
     */

    /**
     * Check whether an email address is already associated with another member.
     *
     * Matching ignores surrounding whitespace and letter case.
     * The current member can be excluded when editing a record.
     */
    public function hasEmailAddressInUse(
        string $email,
        ?int $excludeMemberId = null,
    ): bool {
        $email = strtolower(trim($email));

        if ($email === '') {
            return false;
        }

        $sql = "
        SELECT 1
        FROM member_contacts
        WHERE email_address IS NOT NULL
          AND TRIM(email_address) <> ''
          AND LOWER(TRIM(email_address)) = :email
    ";

        $parameters = [
            'email' => $email,
        ];

        if ($excludeMemberId !== null) {
            $sql .= " AND member_id <> :exclude_member_id";
            $parameters['exclude_member_id'] = $excludeMemberId;
        }

        $sql .= " LIMIT 1";

        $statement = $this->connection()->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchColumn() !== false;
    }

    public function find(int $id): ?array
    {
        $pdo = $this->connection();

        $statement = $pdo->prepare(
            "
        SELECT
            m.id,
            m.member_number,
            m.membership_date,
            m.membership_type,
            m.status,

            mp.first_name,
            mp.middle_name,
            mp.last_name,
            mp.suffix,
            mp.birth_date,
            mp.birth_place,
            mp.sex,
            mp.civil_status,

            mc.mobile_number,
            mc.telephone_number,
            mc.email_address,

            ma.house_number,
            ma.street,
            ma.barangay,
            ma.city,
            ma.province,
            ma.zip_code,

            ml.employment_status,
            ml.occupation,
            ml.employer,
            ml.monthly_income,

            me.highest_educational_attainment,
            me.school_name,
            me.graduation_year

        FROM members AS m

        LEFT JOIN member_profiles AS mp
            ON mp.member_id = m.id

        LEFT JOIN member_contacts AS mc
            ON mc.member_id = m.id

        LEFT JOIN member_addresses AS ma
            ON ma.member_id = m.id

        LEFT JOIN member_livelihoods AS ml
            ON ml.member_id = m.id

        LEFT JOIN member_educations AS me
            ON me.member_id = m.id

        WHERE m.id = :id

        LIMIT 1
        "
        );

        $statement->execute([
            'id' => $id,
        ]);

        $member = $statement->fetch(PDO::FETCH_ASSOC);

        if ($member === false) {
            return null;
        }

        $beneficiaryStatement = $pdo->prepare(
            "
        SELECT
            id,
            first_name,
            middle_name,
            last_name,
            suffix,
            relationship,
            birth_date,
            remarks
        FROM member_beneficiaries
        WHERE member_id = :member_id
        ORDER BY id ASC
        "
        );

        $beneficiaryStatement->execute([
            'member_id' => $id,
        ]);

        $member['beneficiaries'] =
            $beneficiaryStatement->fetchAll(
                PDO::FETCH_ASSOC
            );

        return $member;
    }
}
