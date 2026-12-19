import coreTables from './0001_01_01_000000_create_users_table.js';
import tenantDomain from './2026_12_18_000000_expand_shared_customer_and_tenant_domain.js';
import fieldManagement from './2026_12_18_000001_add_field_management_details.js';
import fieldSchedule from './2026_12_18_000002_add_field_schedule_management.js';
import reservationDetails from './2026_12_18_000003_add_reservation_booking_details.js';
import paymentWorkflow from './2026_12_18_000004_add_payment_workflow_details.js';
import emailVerificationTokens from './2026_12_18_000005_add_email_verification_tokens.js';
import viewsTriggersAndProcedures from './2026_12_18_000006_add_views_triggers_and_procedures.js';

export const migrations = [
    coreTables,
    tenantDomain,
    fieldManagement,
    fieldSchedule,
    reservationDetails,
    paymentWorkflow,
    emailVerificationTokens,
    viewsTriggersAndProcedures,
];
