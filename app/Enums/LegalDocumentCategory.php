<?php

namespace App\Enums;

enum LegalDocumentCategory: string
{
    case AgentContract = 'AGENT_CONTRACT';
    case ManufacturingContract = 'MANUFACTURING_CONTRACT';
    case EmployeeContract = 'EMPLOYEE_CONTRACT';
    case SupplierContract = 'SUPPLIER_CONTRACT';
    case PartnerContract = 'PARTNER_CONTRACT';
    case ServiceContract = 'SERVICE_CONTRACT';
    case Trademark = 'TRADEMARK';
    case License = 'LICENSE';
    case OfficialPaper = 'OFFICIAL_PAPER';
    case Warning = 'WARNING';
}
