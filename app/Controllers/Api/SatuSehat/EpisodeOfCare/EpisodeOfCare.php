<?php

namespace App\Controllers\Api\SatuSehat\EpisodeOfCare;

use App\Controllers\Api\SatuSehat\EpisodeOfCare\EpisodeOfCareBase;

class EpisodeOfCare extends EpisodeOfCareBase
{
    public function buildPayload($row, $encounterId, $keluhanUtamaId = null, $existingId = null)
    {
        // IHS SatuSehat is required for the patient reference
        if (empty($row['IHSSatuSehat'])) {
            return null;
        }

        $orgId = getenv('SATUSEHAT_ORG_ID');
        $episodeId = !empty($row['EpisodeOfCareId']) ? $row['EpisodeOfCareId'] : ($row['Regno'] ?? '');

        $startDate = $this->service->sanitizeFhirDateTime(
            $row['RegDate'] ?? $row['Regdate'] ?? null,
            $row['RegTime'] ?? $row['Regtime'] ?? null
        );

        $status = 'active';
        $period = [
            "start" => $startDate
        ];
        $statusHistory = [
            [
                "status" => "active",
                "period" => [
                    "start" => $startDate
                ]
            ]
        ];

        // Kemkes Rule 10109/10110: Create (POST) EpisodeOfCare tidak boleh langsung status 'finished'.
        // Status 'finished' & period.end hanya diisi saat update (PUT, ketika $existingId tersedia).
        if (!empty($existingId) && !empty($row['TglPulang'])) {
            $pDate = date('Y-m-d', strtotime($row['TglPulang']));
            $pTime = !empty($row['JamPulang']) ? date('H:i:s', strtotime($row['JamPulang'])) : date('H:i:s');
            $endDate = $this->service->sanitizeFhirDateTime($pDate, $pTime);

            if (strtotime($endDate) < strtotime($startDate)) {
                $endDate = $startDate;
            }

            $status = 'finished';
            $period["end"] = $endDate;
            $statusHistory = [
                [
                    "status" => "active",
                    "period" => [
                        "start" => $startDate,
                        "end" => $endDate
                    ]
                ],
                [
                    "status" => "finished",
                    "period" => [
                        "start" => $endDate,
                        "end" => $endDate
                    ]
                ]
            ];
        }

        $payload = [
            "resourceType" => "EpisodeOfCare",
            "identifier" => [
                [
                    "system" => "http://sys-ids.kemkes.go.id/episode-of-care/" . $orgId,
                    "value" => $episodeId
                ]
            ],
            "status" => $status,
            "statusHistory" => $statusHistory,
            "type" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/episodeofcare-type",
                            "code" => "hacc",
                            "display" => "Home and Community Care"
                        ]
                    ]
                ]
            ],
            "patient" => [
                "reference" => "Patient/" . $row['IHSSatuSehat'],
                "display" => $row['Firstname'] ?? ''
            ],
            "managingOrganization" => [
                "reference" => "Organization/" . $orgId
            ],
            "period" => $period
        ];

        if (!empty($existingId)) {
            $payload["id"] = $existingId;
        }

        if (!empty($row['KdDocSatuSehat'])) {
            $payload["careManager"] = [
                "reference" => "Practitioner/" . $row['KdDocSatuSehat'],
                "display" => $row['NmDoc'] ?? ''
            ];
        }

        if (!empty($keluhanUtamaId)) {
            $conditionRef = $keluhanUtamaId;
            if (strpos($conditionRef, 'urn:uuid:') !== 0) {
                $conditionRef = "Condition/" . $conditionRef;
            }
            $payload["diagnosis"] = [
                [
                    "condition" => [
                        "reference" => $conditionRef,
                        "display" => $row['Subjective'] ?? ''
                    ],
                    "role" => [
                        "coding" => [
                            [
                                "system" => "http://terminology.hl7.org/CodeSystem/diagnosis-role",
                                "code" => "CC",
                                "display" => "Chief Complaint"
                            ]
                        ]
                    ],
                    "rank" => 1
                ]
            ];
        }

        return $payload;
    }

    public function push($row, $encounterId, $keluhanUtamaId = null)
    {
        $payload = $this->buildPayload($row, $encounterId, $keluhanUtamaId);
        
        if ($payload === null) {
            return null;
        }

        return $this->sendFHIREpisodeOfCare($payload);
    }
}
