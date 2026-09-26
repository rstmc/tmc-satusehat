<?php

namespace App\Controllers\Api\SatuSehat\CarePlan\InstruksiMedikDanKeperawatanPasien;

use App\Controllers\Api\SatuSehat\CarePlan\CarePlanBase;

class InstruksiMedikDanKeperawatanPasien extends CarePlanBase
{
    public function buildPayload($row, $encounterId, $goalId = null)
    {
        $kdDoc = !empty($row['KdDocSatuSehat']) ? $row['KdDocSatuSehat'] : (!empty($row['KDDOCSATUSEHAT']) ? $row['KDDOCSATUSEHAT'] : (!empty($row['KdDPJP']) ? $row['KdDPJP'] : null));

        if (empty($kdDoc) || empty($row['IHSSatuSehat'])) {
            return null;
        }

        $createdDate = $this->service->sanitizeFhirDateTime($row['Regdate'] ?? null, $row['RegTime'] ?? null);

        $planning = trim((string) ($row['Planning'] ?? ''));
        if ($planning === '') {
            $planning = 'Instruksi medik dan keperawatan pasien';
        }

        $orgId = env('SATUSEHAT_ORG_ID') ?: getenv('SATUSEHAT_ORG_ID') ?: ($_ENV['SATUSEHAT_ORG_ID'] ?? '');

        $payload = [
            "resourceType" => "CarePlan",
            "identifier" => [
                [
                    "system" => "http://sys-ids.kemkes.go.id/careplan/" . $orgId,
                    "use"    => "official",
                    "value"  => ($row['Regno'] ?? '') . '-instruksi_medik'
                ]
            ],
            "status" => "active",
            "intent" => "plan",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://snomed.info/sct",
                            "code" => "736271009",
                            "display" => "Outpatient care plan"
                        ]
                    ]
                ]
            ],
            "title" => "Instruksi Medik dan Keperawatan Pasien",
            "description" => $planning,
            "subject" => [
                "reference" => "Patient/" . ($row['IHSSatuSehat'] ?? '')
            ],
            "encounter" => [
                "reference" => "Encounter/" . $encounterId
            ],
            "created" => $createdDate,
            "author" => [
                "reference" => "Practitioner/" . $kdDoc
            ]
        ];

        $patientName = trim((string) ($row['Firstname'] ?? ''));
        if ($patientName !== '') {
            $payload['subject']['display'] = $patientName;
        }

        $doctorName = trim((string) ($row['NmDoc'] ?? ''));
        if ($doctorName !== '') {
            $payload['author']['display'] = $doctorName;
        }

        if (!empty($goalId)) {
            $payload['goal'] = [
                [
                    "reference" => "Goal/" . $goalId
                ]
            ];
        }

        return $payload;
    }

    public function push($row, $encounterId, $goalId = null)
    {
        $payload = $this->buildPayload($row, $encounterId, $goalId);
        if ($payload === null) {
            return null;
        }

        return $this->sendFHIRCarePlan($payload);
    }
}
