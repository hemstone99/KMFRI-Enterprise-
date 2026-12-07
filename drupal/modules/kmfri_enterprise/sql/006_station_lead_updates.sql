-- Updates station leadership from the current KMFRI stations directory.
-- Run against kmfri_services_db; this preserves inquiries and other records.
UPDATE research_stations
SET
  head_of_station = CASE code
    WHEN 'KMFRI-MBA' THEN 'Dr. Paul Orina, PhD'
    WHEN 'KMFRI-KSM' THEN 'Dr. Chrispin Nyamwea'
    WHEN 'KMFRI-NVS' THEN 'Ms. Edna Waithaka'
    WHEN 'KMFRI-SHM' THEN 'Dr. Elisha Mrabu'
    WHEN 'KMFRI-KGT' THEN 'Dr. George Morara'
    WHEN 'KMFRI-SNG' THEN 'Dr. Kevin Obiero'
    WHEN 'KMFRI-BRG' THEN 'Dr. Kobingi Nyakeya'
    WHEN 'KMFRI-TRK' THEN 'Mr. Maurice Obiero'
  END,
  head_title = CASE code
    WHEN 'KMFRI-MBA' THEN 'Director General & CEO'
    ELSE 'Station Coordinator'
  END
WHERE code IN (
  'KMFRI-MBA',
  'KMFRI-KSM',
  'KMFRI-NVS',
  'KMFRI-SHM',
  'KMFRI-KGT',
  'KMFRI-SNG',
  'KMFRI-BRG',
  'KMFRI-TRK'
);
