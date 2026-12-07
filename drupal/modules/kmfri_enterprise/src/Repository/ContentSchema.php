<?php

declare(strict_types=1);

namespace Drupal\kmfri_enterprise\Repository;

/**
 * Editable kmfri_services_db content, described once for the dashboard.
 *
 * Every table the public hub renders is listed here with its fields, so one list
 * page, one form and one delete confirmation (ContentController, ContentForm,
 * ContentDeleteForm) manage all of them. Field types:
 *
 * - text, email, url: single-line input (max = column length)
 * - textarea: multi-line input (rows)
 * - int, decimal: numbers (min, max, step)
 * - bool: checkbox stored as 0/1
 * - enum: select from a fixed list (options)
 * - ref: select from another table (ref = entity key); with 'parent' => TRUE the
 *   value comes from the parent record the list was opened from
 *
 * 'required' means the column is NOT NULL without a usable default; optional
 * fields store NULL when left empty.
 */
final class ContentSchema {

  /**
   * Content sections in sidebar / overview order.
   */
  public const ENTITIES = [
    'services' => [
      'label' => 'Service portfolios',
      'singular' => 'service portfolio',
      'icon' => 'briefcase',
      'table' => 'services',
      'pk' => ['id'],
      'title' => 'title',
      'order' => 'display_order, id',
      'search' => ['title', 'code', 'slug', 'short_description'],
      'columns' => ['code' => 'Code', 'title' => 'Title', 'category_id' => 'Category', 'status' => 'Status', 'display_order' => 'Order'],
      'description' => 'The service portfolios behind the catalogue divisions and the quotation form: overview text, contacts, status and their tariffs, capabilities, requirements and centres.',
      'children' => ['tiers', 'capabilities', 'requirements', 'service_stations', 'charter'],
      'public' => ['route' => 'kmfri_enterprise.service', 'param' => 'slug', 'field' => 'slug'],
      'fields' => [
        'category_id' => ['type' => 'ref', 'ref' => 'categories', 'label' => 'Category', 'required' => TRUE],
        'code' => ['type' => 'text', 'label' => 'Service code', 'max' => 30, 'required' => TRUE, 'help' => 'Unique, e.g. KMF-LAB-01.'],
        'title' => ['type' => 'text', 'label' => 'Title', 'max' => 200, 'required' => TRUE],
        'slug' => ['type' => 'slug', 'label' => 'Web address', 'max' => 200, 'required' => TRUE, 'help' => 'Lower-case words joined by hyphens; used in /enterprise/services/…'],
        'short_description' => ['type' => 'textarea', 'label' => 'Short description', 'rows' => 3, 'required' => TRUE],
        'full_overview' => ['type' => 'textarea', 'label' => 'Full overview', 'rows' => 8, 'required' => TRUE],
        'remarks' => ['type' => 'text', 'label' => 'Target clientele', 'max' => 255, 'required' => TRUE],
        'turnaround_time' => ['type' => 'text', 'label' => 'Turnaround time', 'max' => 100, 'required' => TRUE],
        'iso_standard' => ['type' => 'text', 'label' => 'Quality standard', 'max' => 150],
        'contact_officer_title' => ['type' => 'text', 'label' => 'Contact officer', 'max' => 150, 'required' => TRUE],
        'contact_email' => ['type' => 'email', 'label' => 'Contact email', 'max' => 150, 'required' => TRUE],
        'contact_phone' => ['type' => 'text', 'label' => 'Contact phone', 'max' => 50, 'required' => TRUE],
        'featured_image' => ['type' => 'text', 'label' => 'Featured image', 'max' => 255, 'help' => 'Path inside the module, e.g. images/analytical-lab.webp.'],
        'status' => ['type' => 'enum', 'label' => 'Status', 'options' => ['active' => 'Active', 'coming_soon' => 'Coming soon', 'pilot' => 'Pilot'], 'default' => 'active'],
        'display_order' => ['type' => 'int', 'label' => 'Display order', 'default' => 0],
      ],
    ],
    'tiers' => [
      'label' => 'Pricing tiers',
      'singular' => 'pricing tier',
      'icon' => 'receipt',
      'table' => 'pricing_tiers',
      'pk' => ['id'],
      'title' => 'tier_name',
      'parent' => ['field' => 'service_id', 'entity' => 'services'],
      'order' => 'service_id, display_order, id',
      'search' => ['tier_name', 'unit_description'],
      'columns' => ['service_id' => 'Service', 'register_no' => 'Reg. no', 'tier_name' => 'Tier', 'cost_kes' => 'Ksh', 'unit_description' => 'Unit', 'is_active' => 'Active'],
      'description' => 'Quotable tariffs offered on the quotation form and used for its cost estimate. Tiers already quoted cannot be deleted: deactivate them instead.',
      'fields' => [
        'service_id' => ['type' => 'ref', 'ref' => 'services', 'label' => 'Service', 'required' => TRUE, 'parent' => TRUE],
        'register_no' => ['type' => 'int', 'label' => 'Catalogue register no.', 'min' => 1, 'max' => 65535, 'help' => 'Links the tier to a catalogue register row; its amount then follows that row.'],
        'tier_name' => ['type' => 'text', 'label' => 'Tier name', 'max' => 200, 'required' => TRUE],
        'unit_description' => ['type' => 'text', 'label' => 'Charging unit', 'max' => 100, 'required' => TRUE, 'help' => 'e.g. per sample, per 1000 fingerlings.'],
        'cost_kes' => ['type' => 'decimal', 'label' => 'Cost (Ksh)', 'min' => 0, 'step' => '0.01', 'required' => TRUE],
        'cost_usd' => ['type' => 'decimal', 'label' => 'Cost (USD)', 'min' => 0, 'step' => '0.01'],
        'turnaround_time' => ['type' => 'text', 'label' => 'Turnaround time', 'max' => 100, 'required' => TRUE],
        'vat_applicable' => ['type' => 'bool', 'label' => '16% VAT applies', 'default' => 0],
        'is_active' => ['type' => 'bool', 'label' => 'Offered on the quotation form', 'default' => 1],
        'display_order' => ['type' => 'int', 'label' => 'Display order', 'default' => 0],
      ],
    ],
    'capabilities' => [
      'label' => 'Capabilities',
      'singular' => 'capability',
      'icon' => 'microscope',
      'table' => 'service_capabilities',
      'pk' => ['id'],
      'title' => 'capability_title',
      'parent' => ['field' => 'service_id', 'entity' => 'services'],
      'order' => 'service_id, display_order, id',
      'search' => ['capability_title', 'equipment_used'],
      'columns' => ['service_id' => 'Service', 'capability_title' => 'Capability', 'equipment_used' => 'Equipment', 'detection_limit' => 'Detection limit'],
      'description' => 'Technical capabilities of each service portfolio, published through the hub’s services API (/api/kmfri/services) for partner systems.',
      'fields' => [
        'service_id' => ['type' => 'ref', 'ref' => 'services', 'label' => 'Service', 'required' => TRUE, 'parent' => TRUE],
        'capability_title' => ['type' => 'text', 'label' => 'Capability', 'max' => 255, 'required' => TRUE],
        'equipment_used' => ['type' => 'text', 'label' => 'Equipment used', 'max' => 200],
        'detection_limit' => ['type' => 'text', 'label' => 'Detection limit', 'max' => 100],
        'display_order' => ['type' => 'int', 'label' => 'Display order', 'default' => 0],
      ],
    ],
    'requirements' => [
      'label' => 'Client requirements',
      'singular' => 'requirement',
      'icon' => 'clipboard-list',
      'table' => 'service_requirements',
      'pk' => ['id'],
      'title' => 'requirement_title',
      'parent' => ['field' => 'service_id', 'entity' => 'services'],
      'order' => 'service_id, display_order, id',
      'search' => ['requirement_title', 'requirement_text'],
      'columns' => ['service_id' => 'Service', 'requirement_title' => 'Requirement', 'is_mandatory' => 'Mandatory'],
      'description' => 'What clients must provide before a service starts, shown as “how to get it” steps on the catalogue division pages.',
      'fields' => [
        'service_id' => ['type' => 'ref', 'ref' => 'services', 'label' => 'Service', 'required' => TRUE, 'parent' => TRUE],
        'requirement_title' => ['type' => 'text', 'label' => 'Title', 'max' => 150, 'required' => TRUE],
        'requirement_text' => ['type' => 'textarea', 'label' => 'Details', 'rows' => 4, 'required' => TRUE],
        'is_mandatory' => ['type' => 'bool', 'label' => 'Mandatory', 'default' => 1],
        'display_order' => ['type' => 'int', 'label' => 'Display order', 'default' => 0],
      ],
    ],
    'service_stations' => [
      'label' => 'Service centres',
      'singular' => 'service centre',
      'icon' => 'map-pin',
      'table' => 'service_stations_map',
      'pk' => ['service_id', 'station_id'],
      'title' => 'station_id',
      'parent' => ['field' => 'service_id', 'entity' => 'services'],
      'order' => 'service_id, is_lead_centre DESC, station_id',
      'search' => [],
      'columns' => ['service_id' => 'Service', 'station_id' => 'Research centre', 'is_lead_centre' => 'Lead centre'],
      'description' => 'Which research centres deliver each service portfolio; decides what each station page lists under services offered.',
      'fields' => [
        'service_id' => ['type' => 'ref', 'ref' => 'services', 'label' => 'Service', 'required' => TRUE, 'parent' => TRUE],
        'station_id' => ['type' => 'ref', 'ref' => 'stations', 'label' => 'Research centre', 'required' => TRUE],
        'is_lead_centre' => ['type' => 'bool', 'label' => 'Lead centre for this service', 'default' => 0],
      ],
    ],
    'catalogue' => [
      'label' => 'Catalogue register',
      'singular' => 'register entry',
      'icon' => 'layers',
      'table' => 'catalogue_items',
      'pk' => ['register_no'],
      'title' => 'name',
      'order' => 'register_no',
      'search' => ['name', 'blurb', 'node_id'],
      'columns' => ['register_no' => 'No.', 'name' => 'Service', 'node_id' => 'Group', 'fee_kes' => 'Ksh', 'fee_unit' => 'Unit', 'availability' => 'Availability'],
      'description' => 'The official service register published in the catalogue. Changing a fee here also updates the linked quotation tier.',
      'no_add' => TRUE,
      'no_delete' => TRUE,
      'fields' => [
        'name' => ['type' => 'text', 'label' => 'Service name', 'max' => 255, 'required' => TRUE],
        'blurb' => ['type' => 'textarea', 'label' => 'Description', 'rows' => 3],
        'fee_kes' => ['type' => 'decimal', 'label' => 'Fee (Ksh)', 'min' => 0, 'step' => '0.01', 'help' => 'Leave empty when the service is priced on quotation.'],
        'fee_unit' => ['type' => 'text', 'label' => 'Charging unit', 'max' => 60, 'help' => 'As stated in the register, e.g. per sample.'],
        'fee_note' => ['type' => 'text', 'label' => 'Fee note', 'max' => 60, 'help' => 'Shown instead of a fee, e.g. Free.'],
        'availability' => ['type' => 'enum', 'label' => 'Availability', 'required' => TRUE, 'options' => ['online' => 'Online (eCitizen)', 'partial' => 'Partially digitised', 'office' => 'At a KMFRI centre', 'planned' => 'Planned']],
        'priority' => ['type' => 'enum', 'label' => 'Priority', 'options' => ['High' => 'High', 'Medium' => 'Medium', 'Low' => 'Low'], 'default' => 'High'],
      ],
    ],
    'catalogue_groups' => [
      'label' => 'Catalogue groups',
      'singular' => 'catalogue group',
      'icon' => 'folder-tree',
      'table' => 'catalogue_nodes',
      'pk' => ['id'],
      'title' => 'title',
      'order' => 'division_id, depth, display_order',
      'search' => ['title', 'summary', 'url_path'],
      'columns' => ['url_path' => 'Web address', 'title' => 'Title', 'depth' => 'Level'],
      'description' => 'Titles and summaries of the catalogue divisions and service groups. Web addresses are fixed.',
      'no_add' => TRUE,
      'no_delete' => TRUE,
      'fields' => [
        'title' => ['type' => 'text', 'label' => 'Title', 'max' => 200, 'required' => TRUE],
        'summary' => ['type' => 'textarea', 'label' => 'Summary', 'rows' => 3],
      ],
    ],
    'stations' => [
      'label' => 'Research centres',
      'singular' => 'research centre',
      'icon' => 'building-2',
      'table' => 'research_stations',
      'pk' => ['id'],
      'title' => 'name',
      'order' => 'id',
      'search' => ['name', 'code', 'location', 'county', 'head_of_station'],
      'columns' => ['code' => 'Code', 'name' => 'Name', 'county' => 'County', 'head_of_station' => 'Head', 'operational_status' => 'Status'],
      'description' => 'Research stations and centres: leadership, contacts, location and facilities.',
      'children' => ['facilities', 'station_services'],
      'fields' => [
        'name' => ['type' => 'text', 'label' => 'Name', 'max' => 150, 'required' => TRUE],
        'code' => ['type' => 'text', 'label' => 'Code', 'max' => 20, 'required' => TRUE, 'help' => 'Unique, e.g. KMFRI-MBA.'],
        'station_type' => ['type' => 'enum', 'label' => 'Type', 'options' => ['headquarters' => 'Headquarters', 'freshwater_centre' => 'Freshwater centre', 'mariculture_station' => 'Mariculture station', 'aquaculture_station' => 'Aquaculture station', 'sub_station' => 'Sub-station'], 'default' => 'sub_station'],
        'location' => ['type' => 'text', 'label' => 'Location', 'max' => 200, 'required' => TRUE],
        'county' => ['type' => 'text', 'label' => 'County', 'max' => 100, 'required' => TRUE],
        'description' => ['type' => 'textarea', 'label' => 'Description', 'rows' => 4],
        'head_of_station' => ['type' => 'text', 'label' => 'Head of station', 'max' => 150, 'required' => TRUE],
        'head_title' => ['type' => 'text', 'label' => 'Head’s title', 'max' => 100],
        'contact_email' => ['type' => 'email', 'label' => 'Contact email', 'max' => 150, 'required' => TRUE],
        'contact_phone' => ['type' => 'text', 'label' => 'Contact phone', 'max' => 50, 'required' => TRUE],
        'physical_address' => ['type' => 'textarea', 'label' => 'Physical address', 'rows' => 2],
        'postal_address' => ['type' => 'text', 'label' => 'Postal address', 'max' => 150],
        'latitude' => ['type' => 'decimal', 'label' => 'Latitude', 'min' => -90, 'max' => 90, 'step' => '0.0000001'],
        'longitude' => ['type' => 'decimal', 'label' => 'Longitude', 'min' => -180, 'max' => 180, 'step' => '0.0000001'],
        'operational_status' => ['type' => 'enum', 'label' => 'Operational status', 'options' => ['active' => 'Active', 'under_expansion' => 'Under expansion', 'seasonal' => 'Seasonal'], 'default' => 'active'],
      ],
    ],
    'facilities' => [
      'label' => 'Station facilities',
      'singular' => 'facility',
      'icon' => 'flask-conical',
      'table' => 'station_facilities',
      'pk' => ['id'],
      'title' => 'facility_name',
      'parent' => ['field' => 'station_id', 'entity' => 'stations'],
      'order' => 'station_id, id',
      'search' => ['facility_name', 'accreditation_details', 'capacity_description'],
      'columns' => ['station_id' => 'Research centre', 'facility_name' => 'Facility', 'facility_type' => 'Type', 'accreditation_details' => 'Accreditation'],
      'description' => 'Laboratories, hatcheries, berths and other facilities listed as each station’s focus areas on the station pages.',
      'fields' => [
        'station_id' => ['type' => 'ref', 'ref' => 'stations', 'label' => 'Research centre', 'required' => TRUE, 'parent' => TRUE],
        'facility_name' => ['type' => 'text', 'label' => 'Facility', 'max' => 150, 'required' => TRUE],
        'facility_type' => ['type' => 'enum', 'label' => 'Type', 'required' => TRUE, 'options' => ['laboratory' => 'Laboratory', 'hatchery' => 'Hatchery', 'vessel_berth' => 'Vessel berth', 'data_centre' => 'Data centre', 'auditorium' => 'Auditorium', 'incubation_hub' => 'Incubation hub']],
        'accreditation_details' => ['type' => 'text', 'label' => 'Accreditation', 'max' => 150],
        'capacity_description' => ['type' => 'text', 'label' => 'Capacity', 'max' => 200],
      ],
    ],
    'station_services' => [
      'label' => 'Services at this centre',
      'singular' => 'service at this centre',
      'icon' => 'map-pin',
      'table' => 'service_stations_map',
      'pk' => ['service_id', 'station_id'],
      'title' => 'service_id',
      'parent' => ['field' => 'station_id', 'entity' => 'stations'],
      'order' => 'station_id, is_lead_centre DESC, service_id',
      'search' => [],
      'columns' => ['station_id' => 'Research centre', 'service_id' => 'Service', 'is_lead_centre' => 'Lead centre'],
      'description' => 'The services each research centre delivers.',
      'hidden' => TRUE,
      'fields' => [
        'station_id' => ['type' => 'ref', 'ref' => 'stations', 'label' => 'Research centre', 'required' => TRUE, 'parent' => TRUE],
        'service_id' => ['type' => 'ref', 'ref' => 'services', 'label' => 'Service', 'required' => TRUE],
        'is_lead_centre' => ['type' => 'bool', 'label' => 'Lead centre for this service', 'default' => 0],
      ],
    ],
    'vessels' => [
      'label' => 'Research vessels',
      'singular' => 'research vessel',
      'icon' => 'ship',
      'table' => 'research_vessels',
      'pk' => ['id'],
      'title' => 'vessel_name',
      'order' => 'length_metres DESC, id',
      'search' => ['vessel_name', 'home_port', 'primary_scientific_gear'],
      'columns' => ['vessel_name' => 'Vessel', 'home_port' => 'Home port', 'charter_rate_kes_per_day' => 'Ksh / day', 'status' => 'Status'],
      'description' => 'Vessel specifications and day charter rates shown under research vessel hire.',
      'fields' => [
        'vessel_name' => ['type' => 'text', 'label' => 'Vessel name', 'max' => 100, 'required' => TRUE],
        'home_port' => ['type' => 'text', 'label' => 'Home port', 'max' => 100, 'required' => TRUE],
        'length_metres' => ['type' => 'decimal', 'label' => 'Length (m)', 'min' => 0, 'step' => '0.01', 'required' => TRUE],
        'beam_metres' => ['type' => 'decimal', 'label' => 'Beam (m)', 'min' => 0, 'step' => '0.01', 'required' => TRUE],
        'draft_metres' => ['type' => 'decimal', 'label' => 'Draft (m)', 'min' => 0, 'step' => '0.01', 'required' => TRUE],
        'gross_tonnage' => ['type' => 'int', 'label' => 'Gross tonnage', 'min' => 0, 'required' => TRUE],
        'max_speed_knots' => ['type' => 'decimal', 'label' => 'Maximum speed (knots)', 'min' => 0, 'step' => '0.01', 'required' => TRUE],
        'cruise_speed_knots' => ['type' => 'decimal', 'label' => 'Cruising speed (knots)', 'min' => 0, 'step' => '0.01', 'required' => TRUE],
        'endurance_days' => ['type' => 'int', 'label' => 'Endurance (days)', 'min' => 0, 'required' => TRUE],
        'scientist_berths' => ['type' => 'int', 'label' => 'Scientist berths', 'min' => 0, 'required' => TRUE],
        'crew_berths' => ['type' => 'int', 'label' => 'Crew berths', 'min' => 0, 'required' => TRUE],
        'primary_scientific_gear' => ['type' => 'textarea', 'label' => 'Scientific gear', 'rows' => 4, 'required' => TRUE],
        'charter_rate_kes_per_day' => ['type' => 'decimal', 'label' => 'Charter rate (Ksh / day)', 'min' => 0, 'step' => '0.01', 'required' => TRUE],
        'charter_rate_usd_per_day' => ['type' => 'decimal', 'label' => 'Charter rate (USD / day)', 'min' => 0, 'step' => '0.01', 'required' => TRUE],
        'status' => ['type' => 'enum', 'label' => 'Status', 'options' => ['available' => 'Available', 'on_expedition' => 'On expedition', 'maintenance' => 'Maintenance'], 'default' => 'available'],
      ],
    ],
    'datasets' => [
      'label' => 'Marine datasets',
      'singular' => 'dataset',
      'icon' => 'database',
      'table' => 'scientific_datasets',
      'pk' => ['id'],
      'title' => 'dataset_title',
      'order' => 'id',
      'search' => ['dataset_title', 'dataset_code', 'coverage_area'],
      'columns' => ['dataset_code' => 'Code', 'dataset_title' => 'Dataset', 'data_format' => 'Format', 'tariff_kes' => 'Ksh', 'academic_concession_kes' => 'Academic Ksh'],
      'description' => 'Datasets and their tariffs offered under marine data services.',
      'fields' => [
        'dataset_title' => ['type' => 'text', 'label' => 'Title', 'max' => 200, 'required' => TRUE],
        'dataset_code' => ['type' => 'text', 'label' => 'Code', 'max' => 50, 'required' => TRUE],
        'coverage_area' => ['type' => 'text', 'label' => 'Coverage area', 'max' => 150, 'required' => TRUE],
        'spatial_resolution' => ['type' => 'text', 'label' => 'Spatial resolution', 'max' => 100, 'required' => TRUE],
        'temporal_range' => ['type' => 'text', 'label' => 'Temporal range', 'max' => 100, 'required' => TRUE],
        'data_format' => ['type' => 'text', 'label' => 'Format', 'max' => 50, 'required' => TRUE, 'help' => 'e.g. NetCDF, GeoTIFF, CSV.'],
        'tariff_kes' => ['type' => 'decimal', 'label' => 'Tariff (Ksh)', 'min' => 0, 'step' => '0.01', 'required' => TRUE],
        'academic_concession_kes' => ['type' => 'decimal', 'label' => 'Academic concession (Ksh)', 'min' => 0, 'step' => '0.01', 'required' => TRUE],
        'curating_centre' => ['type' => 'text', 'label' => 'Curating centre', 'max' => 100],
      ],
    ],
    'charter' => [
      'label' => 'Service charter',
      'singular' => 'charter commitment',
      'icon' => 'scroll-text',
      'table' => 'service_charter',
      'pk' => ['id'],
      'title' => 'service_name',
      'parent' => ['field' => 'service_id', 'entity' => 'services'],
      'parent_optional' => TRUE,
      'order' => 'id',
      'search' => ['service_name', 'official_fee_summary', 'responsible_officer'],
      'columns' => ['service_name' => 'Service', 'statutory_turnaround_time' => 'Turnaround', 'official_fee_summary' => 'Fee', 'responsible_officer' => 'Officer'],
      'description' => 'Citizen service charter commitments published on the tariffs & charter page.',
      'fields' => [
        'service_id' => ['type' => 'ref', 'ref' => 'services', 'label' => 'Service portfolio', 'required' => TRUE, 'parent' => TRUE],
        'service_name' => ['type' => 'text', 'label' => 'Service as written in the charter', 'max' => 200, 'required' => TRUE],
        'statutory_turnaround_time' => ['type' => 'text', 'label' => 'Statutory turnaround', 'max' => 100, 'required' => TRUE],
        'official_fee_summary' => ['type' => 'text', 'label' => 'Official fee', 'max' => 150, 'required' => TRUE],
        'responsible_officer' => ['type' => 'text', 'label' => 'Responsible officer', 'max' => 150, 'required' => TRUE],
        'redress_channel' => ['type' => 'text', 'label' => 'Redress channel', 'max' => 200],
      ],
    ],
    'categories' => [
      'label' => 'Service categories',
      'singular' => 'service category',
      'icon' => 'tags',
      'table' => 'service_categories',
      'pk' => ['id'],
      'title' => 'name',
      'order' => 'display_order, id',
      'search' => ['name', 'slug'],
      'columns' => ['name' => 'Name', 'slug' => 'Key', 'icon' => 'Icon', 'display_order' => 'Order'],
      'description' => 'Categories that group service portfolios. The key drives icons and directory filters, so keep existing keys unchanged.',
      'fields' => [
        'name' => ['type' => 'text', 'label' => 'Name', 'max' => 100, 'required' => TRUE],
        'slug' => ['type' => 'slug', 'label' => 'Key', 'max' => 100, 'required' => TRUE],
        'description' => ['type' => 'textarea', 'label' => 'Description', 'rows' => 3],
        'icon' => ['type' => 'text', 'label' => 'Icon name', 'max' => 50, 'help' => 'A Lucide icon name, e.g. flask.'],
        'display_order' => ['type' => 'int', 'label' => 'Display order', 'default' => 0],
      ],
    ],
    'feedback' => [
      'label' => 'Client feedback',
      'singular' => 'feedback entry',
      'icon' => 'message-square',
      'table' => 'client_feedback',
      'pk' => ['id'],
      'title' => 'client_name',
      'order' => 'id DESC',
      'search' => ['client_name', 'organization', 'customer_comments'],
      'columns' => ['client_name' => 'Client', 'organization' => 'Organization', 'service_id' => 'Service', 'rating_score' => 'Rating', 'testimonial_approved' => 'Published'],
      'description' => 'Client ratings behind the dashboard’s satisfaction KPI. “Approved as a public testimonial” records consent to quote the comment.',
      'fields' => [
        'service_id' => ['type' => 'ref', 'ref' => 'services', 'label' => 'Service', 'required' => TRUE],
        'inquiry_id' => ['type' => 'int', 'label' => 'Inquiry ID', 'min' => 1, 'help' => 'Optional: the quotation request this feedback is about.'],
        'client_name' => ['type' => 'text', 'label' => 'Client name', 'max' => 150, 'required' => TRUE],
        'organization' => ['type' => 'text', 'label' => 'Organization', 'max' => 200, 'required' => TRUE],
        'rating_score' => ['type' => 'int', 'label' => 'Rating (1–5)', 'min' => 1, 'max' => 5, 'required' => TRUE],
        'turnaround_adherence' => ['type' => 'enum', 'label' => 'Turnaround', 'options' => ['ahead_of_time' => 'Ahead of time', 'on_time' => 'On time', 'delayed' => 'Delayed'], 'default' => 'on_time'],
        'scientific_accuracy_rating' => ['type' => 'enum', 'label' => 'Scientific accuracy', 'options' => ['excellent' => 'Excellent', 'good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor'], 'default' => 'excellent'],
        'customer_comments' => ['type' => 'textarea', 'label' => 'Comments', 'rows' => 4],
        'testimonial_approved' => ['type' => 'bool', 'label' => 'Approved as a public testimonial', 'default' => 0],
      ],
    ],
  ];

  /**
   * Definition of one content type, or NULL.
   */
  public static function get(string $key): ?array {
    $def = self::ENTITIES[$key] ?? NULL;
    return $def === NULL ? NULL : $def + ['key' => $key];
  }

  /**
   * Sections shown in the sidebar and on the content overview.
   *
   * @return array<string, array>
   */
  public static function sections(): array {
    $out = [];
    foreach (self::ENTITIES as $key => $def) {
      if (empty($def['hidden']) && empty($def['parent']) || $key === 'charter') {
        $out[$key] = $def + ['key' => $key];
      }
    }
    return $out;
  }

  /**
   * Encodes a primary key as one URL segment ("12" or "3-5" for composite keys).
   */
  public static function encodeId(array $def, array $row): string {
    return implode('-', array_map(fn (string $c) => (string) $row[$c], $def['pk']));
  }

  /**
   * Decodes a URL segment into [column => value], or NULL when malformed.
   */
  public static function decodeId(array $def, string $id): ?array {
    if ($def['pk'] === ['id'] && $def['table'] === 'catalogue_nodes') {
      return preg_match('/^[a-z0-9-]{1,60}$/', $id) ? ['id' => $id] : NULL;
    }
    $parts = explode('-', $id);
    if (count($parts) !== count($def['pk'])) {
      return NULL;
    }
    $out = [];
    foreach ($def['pk'] as $i => $column) {
      if (!ctype_digit($parts[$i])) {
        return NULL;
      }
      $out[$column] = (int) $parts[$i];
    }
    return $out;
  }

}
