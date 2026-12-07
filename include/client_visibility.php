<?php

// Stable customer key in the QMS Care ledger, including after a company rename.
const QCI_CUSTOMER_ID = 1456;

function canViewQualityCouncil(): bool {
    return !empty($_SESSION['username'])
        && in_array($_SESSION['role'] ?? '', ['Main Admin', 'Admin', 'Finance'], true);
}

/**
 * Apply the same visibility scope before joins, grouping, counts and pagination.
 * The legacy screens share this PDO connection and read these tables under
 * their original names. MariaDB resolves those names to the CTEs for this SELECT.
 */
final class ClientVisibilityPDO extends PDO {
    private ?string $quotedSchema = null;

    private function visibleRead(string $sql): string {
        if (canViewQualityCouncil() || !preg_match('/^\s*select\b/i', $sql)) return $sql;

        $schema = $this->quotedSchema ??= '`' . str_replace('`', '``', parent::query('SELECT DATABASE()')->fetchColumn()) . '`';
        $id = QCI_CUSTOMER_ID;
        $owner = "NOT (customer_id <=> '$id')";
        $service = "service_id NOT IN (SELECT service_id FROM $schema.services WHERE customer_id = '$id')";
        $invoice = "SELECT invoice_id FROM $schema.invoice_details WHERE customer_id = '$id'";
        $quotation = "SELECT quotation_id FROM $schema.quotation_details WHERE custer_id = '$id'";
        $filters = [
            'customer_details' => $owner, 'services' => $owner, 'servicesmv' => $owner,
            'working_services' => $owner, 'customer_services_selected' => $owner,
            'customer_service_flow' => $owner, 'service_contract_attachments' => $owner,
            'invoice_details' => $owner, 'legacy_invoice_link_audit' => $owner,
            'quotation_details' => "NOT (custer_id <=> '$id')",
            'document_upload' => "NOT (cstomer_id <=> '$id')",
            'consulting' => "(service_id IS NULL OR $service) AND (invoice_id IS NULL OR invoice_id NOT IN ($invoice))",
            'certification_body' => "(service_id IS NULL OR $service)",
            'invoice_services' => "invoice_ids IS NULL OR invoice_ids NOT IN ($invoice)",
            'quotation_condition' => "quotationid IS NULL OR quotationid NOT IN ($quotation)",
            'cert_comment' => "cert_id NOT IN (SELECT certification_id FROM $schema.certification_body WHERE NOT ($service))",
            'consulting_comment' => "consulting_id NOT IN (SELECT consulting_id FROM $schema.consulting WHERE NOT ($service) OR invoice_id IN ($invoice))",
            'legacy_receipt_link_audit' => "invoice_id IS NULL OR invoice_id NOT IN ($invoice)",
        ];
        $ctes = [];
        // Only reference tables the query actually uses (some are optional).
        foreach ($filters as $table => $where) {
            if (preg_match('/\b(?:from|join)\s+`?' . $table . '\b/i', $sql)) {
                $ctes[] = "$table AS (SELECT * FROM $schema.$table WHERE $where)";
            }
        }
        return $ctes ? 'WITH ' . implode(', ', $ctes) . ' ' . $sql : $sql;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false {
        return parent::prepare($this->visibleRead($query), $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        return parent::query($this->visibleRead($query), $fetchMode, ...$fetchModeArgs);
    }
}
