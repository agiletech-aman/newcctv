<?php

namespace App\Imports;

use App\Models\LiveStream;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class LiveStreamImport implements ToModel, WithHeadingRow
{


    public $errors = [];       // To store errors
    public $updatedItems = []; // To store updated items

    public function model(array $row)
    {
        // Initialize an array to hold errors for this row
        $rowErrors = [];

        // Validate that 'student_id', 'name', and 'email' are present and not empty
        if (!isset($row['ro_name']) || empty($row['ro_name'])) {
            $rowErrors[] = "Region Name is missing.";
        }
        if (!isset($row['wh_name']) || empty($row['wh_name'])) {
            $rowErrors[] = "Warehouse Name is missing.";
        }
        if (!isset($row['static_ip']) || empty($row['static_ip'])) {
            $rowErrors[] = "static_ip is missing.";
        }
        if (!isset($row['username']) || empty($row['username'])) {
            $rowErrors[] = "username is missing.";
        }
        if (!isset($row['password']) || empty($row['password'])) {
            $rowErrors[] = "password is missing.";
        }
        if (!isset($row['channel']) || empty($row['channel'])) {
            $rowErrors[] = "channel is missing.";
        }
        // If there are any row errors, log them and return null to skip this row
        if (!empty($rowErrors)) {
            $this->errors[] = implode(', ', $rowErrors) . ' in row: ' . json_encode($row);
            return null; // Skip this row
        }

        // Check for existing record by static_ip (if static IP should be unique)
        $existingStream = LiveStream::where('static_ip', $row['static_ip'])->first();
        if ($existingStream) {

            // Update existing student data
            $existingStream->update([
                'ro_name' => trim($row['ro_name']),
                'wh_name' => trim($row['wh_name']),
                'nvr_dvr' => 'NVR',
                'ro_slug' => strtolower(str_replace(' ', '-', preg_replace('/[^A-Za-z0-9 ]/', '', $row['ro_name']))),
                'wh_slug' => strtolower(str_replace(' ', '-', preg_replace('/[^A-Za-z0-9 ]/', '', $row['wh_name']))),
                'static_ip' => trim($row['static_ip']),
                'username' => trim($row['username']),
                'password' => trim($row['password']),
                'port' => trim($row['port']),
                'channel' => trim($row['channel']),
            ]);

            // Store the updated student_id
            $this->updatedItems[] = $row['static_ip'];

            return null; // Don't create a new instance, just update

        }

        return new LiveStream([

            'ro_name' => trim($row['ro_name']),
            'wh_name' => trim($row['wh_name']),
            'nvr_dvr' => 'NVR',
            'ro_slug' => strtolower(str_replace(' ', '-', preg_replace('/[^A-Za-z0-9 ]/', '', $row['ro_name']))),
            'wh_slug' => strtolower(str_replace(' ', '-', preg_replace('/[^A-Za-z0-9 ]/', '', $row['wh_name']))),
            'static_ip' => trim($row['static_ip']),
            'username' => trim($row['username']),
            'password' => trim($row['password']),
            'port' => trim($row['port']),
            'channel' => trim($row['channel']),
        ]);
    }
}
