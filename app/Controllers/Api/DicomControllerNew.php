<?php

namespace App\Controllers\Api;

use CodeIgniter\RESTful\ResourceController;
use CodeIgniter\HTTP\ResponseInterface;

class DicomControllerNew extends ResourceController
{
    private $orthancUrl = 'http://192.168.105.34:8042/';

    public function getDicomByDate($date)
    {
        // Format tanggal: YYYY-MM-DD → YYYYMMDD
        $startDateFormatted = date('Ymd', strtotime($date));
        log_message('debug', 'Tanggal input (Ymd): ' . $startDateFormatted);

        $client = \Config\Services::curlrequest();

        try {
            // ========== 1 CALL LANGSUNG - CARI STUDY PER TANGGAL ==========
            $response = $client->post(
                $this->orthancUrl . 'tools/find',
                [
                    'auth' => ['orthanc', 'orthanc'],
                    'json' => [
                        'Level' => 'Study',
                        'Query' => [
                            'StudyDate' => $startDateFormatted
                        ],
                        'Expand' => true
                    ],
                    'http_errors' => false
                ]
            );

            if ($response->getStatusCode() !== 200) {
                return $this->failServerError('Gagal query Orthanc: ' . $response->getBody());
            }

            $studies = json_decode($response->getBody(), true);

            if (empty($studies)) {
                return $this->respond([], ResponseInterface::HTTP_OK);
            }

            $result = [];

            foreach ($studies as $study) {
                $patientData = $study['PatientMainDicomTags'] ?? [];

                // Ambil PatientID asli
                $rawPatientId = $patientData['PatientID'] ?? 'Unknown';

                // Proses Format: TMC01-xx.xx.xx
                if ($rawPatientId !== 'Unknown' && is_numeric($rawPatientId)) {
                    $paddedId = str_pad($rawPatientId, 6, '0', STR_PAD_LEFT);
                    $chunks = str_split($paddedId, 2);
                    $formattedPatientId = 'TMC01-' . implode('.', $chunks);
                } else {
                    $formattedPatientId = $rawPatientId;
                }

                // Ambil series pertama
                $series = [];
                $modality = '';
                if (!empty($study['Series'])) {
                    $seriesId = is_array($study['Series'][0]) 
                        ? ($study['Series'][0]['ID'] ?? null) 
                        : $study['Series'][0];

                    if ($seriesId) {
                        $seriesResponse = $client->get(
                            $this->orthancUrl . "series/$seriesId",
                            ['auth' => ['orthanc', 'orthanc'], 'http_errors' => false]
                        );
                        $series = json_decode($seriesResponse->getBody(), true);
                        $modality = $series['MainDicomTags']['Modality'] ?? '';
                    }
                }

                $result[] = [
                    'patientData'        => (object)$patientData,
                    'studyDetail'        => (object)$study,
                    'series'             => $series,
                    'PatientID'          => $patientData['PatientID'] ?? 'Unknown',
                    'PatientName'        => $patientData['PatientName'] ?? 'Unknown',
                    'PatientBirthDate'   => $patientData['PatientBirthDate'] ?? 'Unknown',
                    'PatientSex'         => $patientData['PatientSex'] ?? 'Unknown',
                    'StudyDate'          => $study['MainDicomTags']['StudyDate'] ?? 'Unknown',
                    'StudyDescription'   => $study['MainDicomTags']['StudyDescription'] ?? 'Unknown',
                    'AccessionNumber'    => $study['MainDicomTags']['AccessionNumber'] ?? 'Unknown',
                    'Modality'           => $modality,
                ];
            }

            return $this->respond($result, ResponseInterface::HTTP_OK);

        } catch (\Exception $e) {
            log_message('error', 'Error: ' . $e->getMessage());
            return $this->failServerError('Terjadi kesalahan saat mengambil data DICOM.');
        }
    }
}