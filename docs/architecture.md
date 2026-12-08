# Arquitectura · ElectroHR

> Generado con Estoria Spec Tool (vista Mapa) a partir de `docs/architecture/_code.json` (2026-12-08). No se edita a mano: se vuelve a generar después de `php artisan docs:map`.

Laravel 13.6.0 · 92 modelos · 27 módulos

Agrupación funcional: módulos de negocio de `docs:map` (sección `architecture` de `_project.json`).

## Mapa de módulos

Las flechas van del módulo que guarda la llave foránea al módulo del que depende. Borde punteado: en desarrollo (spec aprobado).

```mermaid
flowchart LR
  subgraph area_0["Configuración"]
    direction TB
    m_concept_categories["<b>Familias</b><br/><small>ConceptCategory · ConceptSubcategory</small>"]:::impl
    m_concepts["<b>Conceptos</b><br/><small>Concept · SiteDeliveryConfirmationItem</small>"]:::impl
    m_notifications["<b>Notificaciones</b><br/><small>Notification · NotificationRecipient</small>"]:::impl
    m_usuarios["<b>Usuarios</b><br/><small>User</small><br/><small><i>roles</i></small>"]:::impl
  end
  subgraph area_1["Compras"]
    direction TB
    m_event_followups["<b>Seguimiento de eventos</b><br/><small>PurchaseOrderMilestone · PurchaseOrderMilestoneCredit</small>"]:::impl
    m_invoices["<b>Contado</b><br/><small>PurchaseOrderInvoice</small><br/><small><i>audita</i></small>"]:::impl
    m_payments["<b>Alta de facturas</b><br/><small>Payment</small><br/><small><i>audita · archivos s3</i></small>"]:::impl
    m_purchase_requests["<b>SOLCOMs</b><br/><small>PurchaseRequest · PurchaseRequestChangeNote · PurchaseRequestItem</small><br/><small><i>archivos s3</i></small>"]:::impl
  end
  subgraph area_2["Sin área"]
    direction TB
    m_evidences["<b>Evidences</b><br/><small>PurchaseOrderEvidence</small><br/><small><i>audita</i></small>"]:::impl
    m_maintenance_logs["<b>Maintenance Logs</b><br/><small>MaintenanceLog</small><br/><small><i>archivos s3</i></small>"]:::impl
    m_project_works["<b>Project Works</b><br/><small>ProjectWork</small><br/><small><i>audita</i></small>"]:::impl
    m_supplier_contacts["<b>Supplier Contacts</b><br/><small>SupplierContact</small><br/><small><i>audita</i></small>"]:::impl
    m_supplier_locations["<b>Supplier Locations</b><br/><small>SupplierLocation</small><br/><small><i>audita · archivos s3</i></small>"]:::impl
    m_tool_calibrations["<b>Tool Calibrations</b><br/><small>ToolCalibration</small><br/><small><i>archivos s3</i></small>"]:::impl
  end
  subgraph area_3["Recursos Humanos"]
    direction TB
    m_human_resources["<b>Revisión de incidencias</b><br/><small>AttendanceAlertReview · AttendanceBulkCapture · AttendanceCorrection · AttendanceDayRelease · AttendanceUnlock · FieldAuditItem · Incentive · LateOvertimeRequest · OvertimeDayRelease · Payee · PayrollAdjustment · PayrollAdjustmentCompensation · PayrollEntry · PayrollPeriod · PayrollProject · PayrollSetting · PayrollWorkerDeduction · PositionCategory · RestRequest · SavingsMovement · StaffRequest · StaffRequestLine · StandingDeduction · Worker · WorkerAssignment · WorkerAttendance · WorkerDc3 · WorkerFile · WorkerGroup · WorkerLoan · WorkerLoanMovement · WorkerOvertime · WorkerPayoutMethod · WorkerReleaseRequest · WorkerSalary · WorkerSupport · WorkerTermination · WorkerVacation</small><br/><small><i>audita · archivos s3</i></small>"]:::impl
  end
  subgraph area_4["Almacén"]
    direction TB
    m_material_requests["<b>SOLMATs</b><br/><small>MaterialRequest · MaterialRequestChangeNote · MaterialRequestItem · MaterialRequestItemProjectWork</small><br/><small><i>archivos s3</i></small>"]:::impl
    m_material_vouchers["<b>Vales de Material</b><br/><small>MaterialVoucher · MaterialVoucherItem</small><br/><small><i>audita</i></small>"]:::impl
    m_purchase_orders["<b>Buscar OCs</b><br/><small>PurchaseOrderChangeRequest · PurchaseOrderMilestoneFulfillment</small><br/><small><i>audita</i></small>"]:::impl
  end
  subgraph area_5["Portal Proveedor"]
    direction TB
    m_mobile_assets["<b>Bienes Móviles</b><br/><small>MobileAsset · MobileAssetDocument</small><br/><small><i>audita · archivos s3</i></small>"]:::impl
    m_projects["<b>Proyectos</b><br/><small>Project · ProjectAgreement · ProjectDocument · ProjectEstimate · ProjectEstimateFile · ProjectEstimateInvoice</small><br/><small><i>audita · archivos s3</i></small>"]:::impl
    m_site_deliveries["<b>Entregas en obra</b><br/><small>SiteDeliveryConfirmation · StockExit · StockExitItem</small><br/><small><i>audita</i></small>"]:::impl
    m_supplier_portal["<b>Mis Órdenes de Compra</b><br/><small>PurchaseOrder · PurchaseOrderAnnex · PurchaseOrderItem · PurchaseOrderItemDelivery</small>"]:::impl
    m_suppliers["<b>Proveedores</b><br/><small>Supplier</small><br/><small><i>audita · archivos s3</i></small>"]:::impl
    m_tool_categories["<b>Categorias</b><br/><small>ToolCategory</small>"]:::impl
    m_tool_controls["<b>Control de uso</b><br/><small>ToolControl</small><br/><small><i>audita</i></small>"]:::impl
    m_tools["<b>Registro</b><br/><small>Tool</small><br/><small><i>audita · archivos s3</i></small>"]:::impl
  end
  subgraph area_6["Inventario"]
    direction TB
    m_stocks["<b>Consulta</b><br/><small>StockEntry · StockEntryItem</small><br/><small><i>audita · archivos s3</i></small>"]:::impl
  end
  m_concept_categories -->|"tiene muchos"| m_usuarios
  m_concepts -->|"pertenece a"| m_concept_categories
  m_event_followups -->|"pertenece a"| m_payments
  m_event_followups -->|"pertenece a"| m_supplier_portal
  m_event_followups -->|"pertenece a"| m_usuarios
  m_evidences -->|"pertenece a"| m_event_followups
  m_evidences -->|"pertenece a"| m_invoices
  m_evidences -->|"pertenece a"| m_supplier_portal
  m_evidences -->|"pertenece a"| m_usuarios
  m_human_resources -->|"pertenece a"| m_project_works
  m_human_resources -->|"pertenece a"| m_projects
  m_human_resources -->|"pertenece a"| m_usuarios
  m_invoices -->|"tiene muchos"| m_event_followups
  m_invoices -->|"pertenece a"| m_supplier_portal
  m_maintenance_logs -->|"pertenece a"| m_mobile_assets
  m_material_requests -->|"pertenece a"| m_concept_categories
  m_material_requests -->|"pertenece a"| m_concepts
  m_material_requests -->|"tiene muchos · pertenece a"| m_project_works
  m_material_requests -->|"pertenece a"| m_projects
  m_material_requests -->|"tiene muchos"| m_purchase_requests
  m_material_requests -->|"pertenece a"| m_usuarios
  m_material_vouchers -->|"pertenece a"| m_project_works
  m_material_vouchers -->|"pertenece a"| m_projects
  m_material_vouchers -->|"pertenece a"| m_suppliers
  m_material_vouchers -->|"pertenece a"| m_usuarios
  m_notifications -->|"pertenece a"| m_usuarios
  m_payments -->|"pertenece a"| m_event_followups
  m_payments -->|"pertenece a"| m_invoices
  m_project_works -->|"pertenece a"| m_projects
  m_project_works -->|"pertenece a · tiene muchos"| m_usuarios
  m_projects -->|"tiene muchos"| m_project_works
  m_projects -->|"pertenece a"| m_usuarios
  m_purchase_orders -->|"pertenece a"| m_event_followups
  m_purchase_orders -->|"pertenece a"| m_evidences
  m_purchase_orders -->|"pertenece a"| m_supplier_portal
  m_purchase_orders -->|"pertenece a"| m_usuarios
  m_purchase_requests -->|"pertenece a"| m_concepts
  m_purchase_requests -->|"pertenece a"| m_material_requests
  m_purchase_requests -->|"pertenece a · tiene muchos"| m_project_works
  m_purchase_requests -->|"pertenece a"| m_projects
  m_purchase_requests -->|"pertenece a"| m_usuarios
  m_site_deliveries -->|"pertenece a"| m_concepts
  m_site_deliveries -->|"pertenece a"| m_human_resources
  m_site_deliveries -->|"pertenece a"| m_project_works
  m_site_deliveries -->|"pertenece a"| m_projects
  m_site_deliveries -->|"pertenece a"| m_stocks
  m_site_deliveries -->|"pertenece a"| m_tools
  m_site_deliveries -->|"pertenece a"| m_usuarios
  m_stocks -->|"pertenece a"| m_concepts
  m_stocks -->|"pertenece a"| m_tools
  m_stocks -->|"pertenece a"| m_usuarios
  m_supplier_contacts -->|"pertenece a"| m_suppliers
  m_supplier_locations -->|"pertenece a"| m_suppliers
  m_supplier_portal -->|"pertenece a"| m_concepts
  m_supplier_portal -->|"pertenece a"| m_event_followups
  m_supplier_portal -->|"pertenece a"| m_evidences
  m_supplier_portal -->|"pertenece a"| m_mobile_assets
  m_supplier_portal -->|"pertenece a · tiene muchos"| m_project_works
  m_supplier_portal -->|"pertenece a"| m_projects
  m_supplier_portal -->|"pertenece a"| m_purchase_requests
  m_supplier_portal -->|"pertenece a"| m_suppliers
  m_supplier_portal -->|"pertenece a"| m_usuarios
  m_suppliers -->|"pertenece a"| m_usuarios
  m_tool_calibrations -->|"pertenece a"| m_tools
  m_tool_controls -->|"pertenece a"| m_project_works
  m_tool_controls -->|"pertenece a"| m_tools
  m_tools -->|"pertenece a"| m_tool_categories
  classDef impl fill:#ffffff,stroke:#5b8dee,stroke-width:1.5px,color:#1a1f2e
  classDef dev fill:#ffffff,stroke:#b08d22,stroke-width:1.5px,stroke-dasharray:6 4,color:#1a1f2e
  classDef plan fill:#ffffff,stroke:#a3abbd,stroke-width:1.5px,stroke-dasharray:2 3,color:#1a1f2e,opacity:0.75
  classDef pub fill:#ffffff,stroke:#2c9590,stroke-width:1.5px,color:#1a1f2e
  classDef svc fill:#eceef5,stroke:#8b92a8,stroke-width:1px,color:#1a1f2e
  classDef broken fill:#ffffff,stroke:#d64545,stroke-width:1.5px,stroke-dasharray:4 3,color:#d64545
  style area_0 fill:#f4f5f9,stroke:#c9cfdf,color:#48516e
  style area_1 fill:#f4f5f9,stroke:#c9cfdf,color:#48516e
  style area_2 fill:#f4f5f9,stroke:#c9cfdf,color:#48516e
  style area_3 fill:#f4f5f9,stroke:#c9cfdf,color:#48516e
  style area_4 fill:#f4f5f9,stroke:#c9cfdf,color:#48516e
  style area_5 fill:#f4f5f9,stroke:#c9cfdf,color:#48516e
  style area_6 fill:#f4f5f9,stroke:#c9cfdf,color:#48516e
```

## Modelo de datos

Solo columnas de llaves. El detalle completo de cada modelo está en su spec.

```mermaid
erDiagram
  AttendanceAlertReview {
    bigint reviewed_by_user_id FK
  }
  AttendanceBulkCapture {
    bigint project_work_id FK
    bigint user_id FK
  }
  AttendanceCorrection {
    bigint worker_id FK
    bigint project_work_id FK
    bigint requested_by_user_id FK
    bigint resolved_by_user_id FK "nullable"
  }
  AttendanceDayRelease {
    bigint project_work_id FK
    bigint released_by_user_id FK
  }
  AttendanceUnlock {
    bigint project_work_id FK
    bigint granted_by_user_id FK "nullable"
    bigint revoked_by_user_id FK "nullable"
  }
  Concept {
    bigint concept_category_id FK "nullable"
    bigint concept_subcategory_id FK "nullable"
  }
  ConceptCategory {
    tabla concept_categories
  }
  ConceptSubcategory {
    bigint concept_category_id FK
  }
  FieldAuditItem {
    bigint worker_attendance_id FK
    bigint generated_by_user_id FK
    bigint checked_by_user_id FK "nullable"
  }
  Incentive {
    bigint worker_id FK
    bigint project_work_id FK "nullable"
  }
  LateOvertimeRequest {
    bigint worker_id FK
    bigint project_work_id FK
    bigint requested_by_user_id FK
    bigint resolved_by_user_id FK "nullable"
  }
  MaintenanceLog {
    bigint mobile_asset_id FK
  }
  MaterialRequest {
    bigint project_id FK
    bigint concept_category_id FK "nullable"
    bigint requested_by FK
  }
  MaterialRequestChangeNote {
    bigint material_request_id FK
    bigint requested_by FK
    bigint authorized_by FK "nullable"
    bigint resolved_by FK "nullable"
  }
  MaterialRequestItem {
    bigint material_request_id FK
    bigint concept_id FK "nullable"
  }
  MaterialRequestItemProjectWork {
    bigint material_request_item_id FK
    bigint project_work_id FK
    bigint committed_by FK "nullable"
  }
  MaterialVoucher {
    bigint supplier_id FK
    bigint project_id FK "nullable"
    bigint project_work_id FK "nullable"
    bigint authorized_by FK "nullable"
    bigint created_by FK
  }
  MaterialVoucherItem {
    bigint material_voucher_id FK
  }
  MobileAsset {
    tabla mobile_assets
  }
  MobileAssetDocument {
    bigint mobile_asset_id FK
  }
  Notification {
    int action_by FK "nullable"
  }
  NotificationRecipient {
    bigint notification_id FK
    bigint user_id FK
  }
  OvertimeDayRelease {
    bigint project_work_id FK
    bigint released_by_user_id FK
  }
  Payee {
    bigint created_by_user_id FK
  }
  Payment {
    bigint milestone_id FK
    bigint regularization_invoice_id FK "nullable"
    bigint source_payment_id FK "nullable"
    bigint replaced_by_payment_id FK "nullable"
  }
  PayrollAdjustment {
    bigint payroll_period_id FK
    bigint worker_id FK
    bigint origin_payroll_period_id FK
    bigint origin_payroll_project_id FK "nullable"
    bigint created_by_user_id FK
  }
  PayrollAdjustmentCompensation {
    bigint original_adjustment_id FK
    bigint applied_adjustment_id FK "nullable"
    bigint created_by_user_id FK
  }
  PayrollEntry {
    bigint payroll_project_id FK
    bigint worker_id FK
  }
  PayrollPeriod {
    bigint authorized_by FK "nullable"
    bigint early_cutoff_set_by_user_id FK "nullable"
  }
  PayrollProject {
    bigint payroll_period_id FK
    bigint project_id FK
    bigint reviewed_by_user_id FK "nullable"
    bigint closed_by_user_id FK "nullable"
    bigint returned_by_user_id FK "nullable"
  }
  PayrollSetting {
    bigint updated_by_user_id FK "nullable"
  }
  PayrollWorkerDeduction {
    bigint payroll_period_id FK
    bigint worker_id FK
  }
  PositionCategory {
    tabla position_categories
  }
  Project {
    bigint manager_user_id FK "nullable"
  }
  ProjectAgreement {
    bigint project_id FK
  }
  ProjectDocument {
    bigint project_id FK
  }
  ProjectEstimate {
    bigint project_id FK
    bigint created_by FK
  }
  ProjectEstimateFile {
    bigint project_estimate_id FK
    bigint uploaded_by FK "nullable"
  }
  ProjectEstimateInvoice {
    bigint project_estimate_id FK
    bigint uploaded_by FK "nullable"
  }
  ProjectWork {
    bigint project_id FK
    bigint supervisor_user_id FK "nullable"
    bigint resident_user_id FK "nullable"
  }
  PurchaseOrder {
    bigint parent_id FK "nullable"
    bigint purchase_request_id FK "nullable"
    bigint supplier_id FK
    bigint mobile_asset_id FK "nullable"
    bigint project_id FK "nullable"
    bigint project_work_id FK "nullable"
    bigint buyer_id FK "nullable"
    bigint closed_by FK "nullable"
    bigint authorized_by FK "nullable"
  }
  PurchaseOrderAnnex {
    bigint purchase_order_id FK
  }
  PurchaseOrderChangeRequest {
    bigint purchase_order_id FK
    bigint requested_by FK
    bigint decided_by FK "nullable"
  }
  PurchaseOrderEvidence {
    bigint purchase_order_id FK
    bigint purchase_order_milestone_id FK "nullable"
    bigint purchase_order_invoice_id FK "nullable"
    bigint uploaded_by FK "nullable"
  }
  PurchaseOrderInvoice {
    bigint purchase_order_id FK
  }
  PurchaseOrderItem {
    bigint purchase_order_id FK
    bigint purchase_request_item_id FK "nullable"
    bigint concept_id FK "nullable"
  }
  PurchaseOrderItemDelivery {
    bigint purchase_order_item_id FK
    bigint evidence_id FK "nullable"
    bigint milestone_id FK "nullable"
    bigint delivered_by FK "nullable"
  }
  PurchaseOrderMilestone {
    bigint purchase_order_id FK
    bigint delivery_confirmed_by FK "nullable"
    bigint split_from_milestone_id FK "nullable"
    bigint followup_updated_by FK "nullable"
  }
  PurchaseOrderMilestoneAdjustment {
    bigint milestone_id FK
    bigint user_id FK "nullable"
    bigint partial_milestone_id FK "nullable"
  }
  PurchaseOrderMilestoneCredit {
    bigint purchase_order_id FK
    bigint milestone_id FK
    bigint source_payment_id FK
    bigint user_id FK "nullable"
  }
  PurchaseOrderMilestoneFulfillment {
    bigint purchase_order_milestone_id FK
    bigint evidence_id FK "nullable"
    bigint recorded_by FK "nullable"
  }
  PurchaseRequest {
    bigint material_request_id FK "nullable"
    bigint project_id FK
    bigint project_work_id FK
    bigint requested_by FK
    bigint assigned_to FK "nullable"
  }
  PurchaseRequestChangeNote {
    bigint purchase_request_id FK
    bigint requested_by FK
    bigint direction_decided_by FK "nullable"
    bigint resolved_by FK "nullable"
  }
  PurchaseRequestItem {
    bigint purchase_request_id FK
    bigint concept_id FK "nullable"
  }
  RestRequest {
    bigint worker_id FK
    bigint project_work_id FK
    bigint proposed_by_user_id FK
    bigint resolved_by_user_id FK "nullable"
  }
  SavingsMovement {
    bigint worker_id FK
    bigint project_id FK "nullable"
    bigint reverses_movement_id FK "nullable"
    bigint user_id FK
  }
  SiteDeliveryConfirmation {
    bigint stock_exit_id FK
    bigint confirmed_by FK
  }
  SiteDeliveryConfirmationItem {
    bigint site_delivery_confirmation_id FK
    bigint stock_exit_item_id FK "nullable"
    bigint concept_id FK "nullable"
  }
  StaffRequest {
    bigint project_work_id FK
    bigint requested_by_user_id FK
  }
  StaffRequestLine {
    bigint staff_request_id FK
    bigint worker_id FK
    bigint worker_group_id FK "nullable"
    bigint worker_assignment_id FK "nullable"
    bigint resolved_by_user_id FK "nullable"
  }
  StandingDeduction {
    bigint worker_id FK
    bigint created_by_user_id FK
  }
  StockCertificate {
    bigint stock_entry_id FK
    bigint concept_id FK
    bigint uploaded_by FK
  }
  StockEntry {
    bigint concept_id FK "nullable"
    bigint tool_id FK "nullable"
    bigint created_by FK
  }
  StockEntryItem {
    bigint stock_entry_id FK
    bigint concept_id FK
  }
  StockExit {
    bigint concept_id FK "nullable"
    bigint tool_id FK "nullable"
    bigint recipient_worker_id FK "nullable"
    bigint project_id FK "nullable"
    bigint project_work_id FK "nullable"
    bigint return_stock_entry_id FK "nullable"
    bigint created_by FK
  }
  StockExitItem {
    bigint stock_exit_id FK
    bigint concept_id FK
  }
  Supplier {
    bigint portal_user_id FK "nullable"
    bigint portal_access_managed_by FK "nullable"
  }
  SupplierContact {
    bigint supplier_id FK
  }
  SupplierLocation {
    bigint supplier_id FK
  }
  Tool {
    bigint tool_category_id FK
  }
  ToolCalibration {
    bigint tool_id FK
  }
  ToolCategory {
    bigint parent_id FK "nullable"
  }
  ToolControl {
    bigint tool_id FK
    bigint project_work_id FK
  }
  User {
    tabla users
  }
  UserInfo {
    tabla user_infos
  }
  Worker {
    bigint position_category_id FK "nullable"
    bigint project_work_id FK "nullable"
    bigint field_registered_by_user_id FK "nullable"
    bigint field_project_work_id FK "nullable"
    bigint merged_into_worker_id FK "nullable"
  }
  WorkerAssignment {
    bigint worker_id FK
    bigint project_work_id FK
    bigint worker_group_id FK "nullable"
    bigint replaced_assignment_id FK "nullable"
    bigint approved_by_user_id FK "nullable"
    bigint voided_by_user_id FK "nullable"
  }
  WorkerAttendance {
    bigint worker_id FK
    bigint worker_group_id FK "nullable"
    bigint project_work_id FK "nullable"
    bigint captured_by_user_id FK "nullable"
    bigint changed_by_user_id FK "nullable"
    bigint voided_by_user_id FK "nullable"
  }
  WorkerDc3 {
    bigint worker_id FK
  }
  WorkerFile {
    bigint worker_id FK
  }
  WorkerGroup {
    bigint project_work_id FK "nullable"
  }
  WorkerGroupMember {
    bigint worker_group_id FK
    bigint worker_id FK
  }
  WorkerLoan {
    bigint worker_id FK
    bigint payee_worker_id FK "nullable"
    bigint payee_id FK "nullable"
    bigint created_by_user_id FK
    bigint cancelled_by_user_id FK "nullable"
  }
  WorkerLoanMovement {
    bigint worker_loan_id FK
    bigint project_id FK "nullable"
    bigint reverses_movement_id FK "nullable"
    bigint user_id FK
  }
  WorkerOvertime {
    bigint worker_id FK
    bigint project_work_id FK
    bigint charge_project_work_id FK
    bigint captured_by_user_id FK
    bigint voided_by_user_id FK "nullable"
  }
  WorkerPayoutMethod {
    bigint worker_id FK
    bigint payee_worker_id FK "nullable"
    bigint payee_id FK "nullable"
    bigint set_by_user_id FK
  }
  WorkerReleaseRequest {
    bigint worker_id FK
    bigint worker_assignment_id FK
    bigint project_work_id FK
    bigint requested_by_user_id FK
    bigint resolved_by_user_id FK "nullable"
  }
  WorkerSalary {
    bigint worker_id FK
  }
  WorkerSalaryRate {
    tabla worker_salary_rates
  }
  WorkerSupport {
    bigint worker_id FK
    bigint from_project_work_id FK
    bigint to_project_work_id FK
    bigint set_by_user_id FK
  }
  WorkerTermination {
    bigint worker_id FK
    bigint project_work_id FK "nullable"
    bigint position_category_id FK "nullable"
  }
  WorkerVacation {
    bigint worker_id FK
    bigint requested_by_user_id FK "nullable"
    bigint resolved_by_user_id FK "nullable"
  }
  User ||--o{ AttendanceAlertReview : "reviewed_by_user_id"
  ProjectWork ||--o{ AttendanceBulkCapture : "project_work_id"
  User ||--o{ AttendanceBulkCapture : "user_id"
  Worker ||--o{ AttendanceCorrection : "worker_id"
  ProjectWork ||--o{ AttendanceCorrection : "project_work_id"
  User ||--o{ AttendanceCorrection : "requested_by_user_id"
  User |o--o{ AttendanceCorrection : "resolved_by_user_id"
  ProjectWork ||--o{ AttendanceDayRelease : "project_work_id"
  User ||--o{ AttendanceDayRelease : "released_by_user_id"
  ProjectWork ||--o{ AttendanceUnlock : "project_work_id"
  User |o--o{ AttendanceUnlock : "granted_by_user_id"
  User |o--o{ AttendanceUnlock : "revoked_by_user_id"
  ConceptCategory |o--o{ Concept : "concept_category_id"
  ConceptSubcategory |o--o{ Concept : "concept_subcategory_id"
  ConceptCategory }o--o{ User : "users"
  ConceptCategory ||--o{ ConceptSubcategory : "concept_category_id"
  WorkerAttendance ||--o{ FieldAuditItem : "worker_attendance_id"
  User ||--o{ FieldAuditItem : "generated_by_user_id"
  User |o--o{ FieldAuditItem : "checked_by_user_id"
  Worker ||--o{ Incentive : "worker_id"
  Worker ||--o{ LateOvertimeRequest : "worker_id"
  ProjectWork ||--o{ LateOvertimeRequest : "project_work_id"
  User ||--o{ LateOvertimeRequest : "requested_by_user_id"
  User |o--o{ LateOvertimeRequest : "resolved_by_user_id"
  MobileAsset ||--o{ MaintenanceLog : "mobile_asset_id"
  Project ||--o{ MaterialRequest : "project_id"
  ConceptCategory |o--o{ MaterialRequest : "concept_category_id"
  MaterialRequest }o--o{ ProjectWork : "projectWorks"
  User ||--o{ MaterialRequest : "requested_by"
  MaterialRequest }o--o{ PurchaseRequest : "linkedPurchaseRequests"
  MaterialRequest ||--o{ MaterialRequestChangeNote : "material_request_id"
  User ||--o{ MaterialRequestChangeNote : "requested_by"
  User |o--o{ MaterialRequestChangeNote : "resolved_by"
  User |o--o{ MaterialRequestChangeNote : "authorized_by"
  MaterialRequest ||--o{ MaterialRequestItem : "material_request_id"
  Concept |o--o{ MaterialRequestItem : "concept_id"
  MaterialRequestItem ||--o{ MaterialRequestItemProjectWork : "material_request_item_id"
  ProjectWork ||--o{ MaterialRequestItemProjectWork : "project_work_id"
  User |o--o{ MaterialRequestItemProjectWork : "committed_by"
  Supplier ||--o{ MaterialVoucher : "supplier_id"
  Project |o--o{ MaterialVoucher : "project_id"
  ProjectWork |o--o{ MaterialVoucher : "project_work_id"
  User ||--o{ MaterialVoucher : "created_by"
  User |o--o{ MaterialVoucher : "authorized_by"
  MaterialVoucher ||--o{ MaterialVoucherItem : "material_voucher_id"
  MobileAsset ||--o{ MobileAssetDocument : "mobile_asset_id"
  User |o--o{ Notification : "action_by"
  Notification ||--o{ NotificationRecipient : "notification_id"
  User ||--o{ NotificationRecipient : "user_id"
  ProjectWork ||--o{ OvertimeDayRelease : "project_work_id"
  User ||--o{ OvertimeDayRelease : "released_by_user_id"
  User ||--o{ Payee : "created_by_user_id"
  PurchaseOrderInvoice |o--o{ Payment : "regularization_invoice_id"
  PurchaseOrderMilestone ||--o{ Payment : "milestone_id"
  Payment |o--o{ Payment : "source_payment_id"
  Payment |o--o{ Payment : "replaced_by_payment_id"
  PayrollPeriod ||--o{ PayrollAdjustment : "payroll_period_id"
  PayrollPeriod ||--o{ PayrollAdjustment : "origin_payroll_period_id"
  PayrollProject |o--o{ PayrollAdjustment : "origin_payroll_project_id"
  Worker ||--o{ PayrollAdjustment : "worker_id"
  User ||--o{ PayrollAdjustment : "created_by_user_id"
  PayrollAdjustment ||--o{ PayrollAdjustmentCompensation : "original_adjustment_id"
  PayrollAdjustment |o--o{ PayrollAdjustmentCompensation : "applied_adjustment_id"
  PayrollProject ||--o{ PayrollEntry : "payroll_project_id"
  Worker ||--o{ PayrollEntry : "worker_id"
  User |o--o{ PayrollPeriod : "authorized_by"
  User |o--o{ PayrollPeriod : "early_cutoff_set_by_user_id"
  PayrollPeriod ||--o{ PayrollProject : "payroll_period_id"
  Project ||--o{ PayrollProject : "project_id"
  User |o--o{ PayrollProject : "reviewed_by_user_id"
  User |o--o{ PayrollProject : "closed_by_user_id"
  User |o--o{ PayrollSetting : "updated_by_user_id"
  PayrollPeriod ||--o{ PayrollWorkerDeduction : "payroll_period_id"
  Worker ||--o{ PayrollWorkerDeduction : "worker_id"
  User |o--o{ Project : "manager_user_id"
  Project ||--o{ ProjectAgreement : "project_id"
  ProjectAgreement }o--o{ ProjectWork : "works"
  Project ||--o{ ProjectDocument : "project_id"
  Project ||--o{ ProjectEstimate : "project_id"
  User ||--o{ ProjectEstimate : "created_by"
  ProjectEstimate ||--o{ ProjectEstimateFile : "project_estimate_id"
  User |o--o{ ProjectEstimateFile : "uploaded_by"
  ProjectEstimate ||--o{ ProjectEstimateInvoice : "project_estimate_id"
  User |o--o{ ProjectEstimateInvoice : "uploaded_by"
  Project ||--o{ ProjectWork : "project_id"
  User |o--o{ ProjectWork : "supervisor_user_id"
  User |o--o{ ProjectWork : "resident_user_id"
  ProjectWork }o--o{ User : "captureSupervisors"
  ProjectAgreement }o--o{ ProjectWork : "agreements"
  User |o--o{ PurchaseOrder : "closed_by"
  User |o--o{ PurchaseOrder : "authorized_by"
  PurchaseOrder ||--o| PurchaseOrderChangeRequest : "pendingChangeRequest"
  User |o--o{ PurchaseOrder : "buyer_id"
  Supplier ||--o{ PurchaseOrder : "supplier_id"
  MobileAsset |o--o{ PurchaseOrder : "mobile_asset_id"
  Project |o--o{ PurchaseOrder : "project_id"
  ProjectWork |o--o{ PurchaseOrder : "project_work_id"
  ProjectWork }o--o{ PurchaseOrder : "projectWorks"
  PurchaseOrder |o--o{ PurchaseOrder : "parent_id"
  PurchaseOrder ||--o| PurchaseOrderAnnex : "annex"
  PurchaseRequest |o--o{ PurchaseOrder : "purchase_request_id"
  PurchaseOrder ||--o{ PurchaseOrderAnnex : "purchase_order_id"
  PurchaseOrder ||--o{ PurchaseOrderChangeRequest : "purchase_order_id"
  User ||--o{ PurchaseOrderChangeRequest : "requested_by"
  User |o--o{ PurchaseOrderChangeRequest : "decided_by"
  PurchaseOrder ||--o{ PurchaseOrderEvidence : "purchase_order_id"
  PurchaseOrderMilestone |o--o{ PurchaseOrderEvidence : "purchase_order_milestone_id"
  PurchaseOrderInvoice |o--o{ PurchaseOrderEvidence : "purchase_order_invoice_id"
  User |o--o{ PurchaseOrderEvidence : "uploaded_by"
  PurchaseOrder ||--o{ PurchaseOrderInvoice : "purchase_order_id"
  PurchaseOrderInvoice }o--o{ PurchaseOrderMilestone : "milestones"
  PurchaseOrder ||--o{ PurchaseOrderItem : "purchase_order_id"
  Concept |o--o{ PurchaseOrderItem : "concept_id"
  PurchaseRequestItem |o--o{ PurchaseOrderItem : "purchase_request_item_id"
  PurchaseOrderItem ||--o{ PurchaseOrderItemDelivery : "purchase_order_item_id"
  PurchaseOrderEvidence |o--o{ PurchaseOrderItemDelivery : "evidence_id"
  PurchaseOrderMilestone |o--o{ PurchaseOrderItemDelivery : "milestone_id"
  User |o--o{ PurchaseOrderItemDelivery : "delivered_by"
  User |o--o{ PurchaseOrderMilestone : "followup_updated_by"
  User |o--o{ PurchaseOrderMilestone : "delivery_confirmed_by"
  PurchaseOrder ||--o{ PurchaseOrderMilestone : "purchase_order_id"
  PurchaseOrderMilestone |o--o{ PurchaseOrderMilestone : "split_from_milestone_id"
  PurchaseOrderMilestone ||--o{ PurchaseOrderMilestoneAdjustment : "adjustments"
  PurchaseOrderInvoice }o--o{ PurchaseOrderMilestone : "invoices"
  User |o--o{ PurchaseOrderMilestoneAdjustment : "user_id"
  PurchaseOrder ||--o{ PurchaseOrderMilestoneCredit : "purchase_order_id"
  PurchaseOrderMilestone ||--o{ PurchaseOrderMilestoneCredit : "milestone_id"
  Payment ||--o{ PurchaseOrderMilestoneCredit : "source_payment_id"
  User |o--o{ PurchaseOrderMilestoneCredit : "user_id"
  PurchaseOrderMilestone ||--o{ PurchaseOrderMilestoneFulfillment : "purchase_order_milestone_id"
  PurchaseOrderEvidence |o--o{ PurchaseOrderMilestoneFulfillment : "evidence_id"
  User |o--o{ PurchaseOrderMilestoneFulfillment : "recorded_by"
  MaterialRequest |o--o{ PurchaseRequest : "material_request_id"
  MaterialRequest }o--o{ PurchaseRequest : "materialRequests"
  Project ||--o{ PurchaseRequest : "project_id"
  ProjectWork ||--o{ PurchaseRequest : "project_work_id"
  ProjectWork }o--o{ PurchaseRequest : "projectWorks"
  User ||--o{ PurchaseRequest : "requested_by"
  User |o--o{ PurchaseRequest : "assigned_to"
  PurchaseRequest ||--o{ PurchaseRequestChangeNote : "purchase_request_id"
  User ||--o{ PurchaseRequestChangeNote : "requested_by"
  User |o--o{ PurchaseRequestChangeNote : "resolved_by"
  User |o--o{ PurchaseRequestChangeNote : "direction_decided_by"
  PurchaseRequest ||--o{ PurchaseRequestItem : "purchase_request_id"
  Concept |o--o{ PurchaseRequestItem : "concept_id"
  Worker ||--o{ RestRequest : "worker_id"
  ProjectWork ||--o{ RestRequest : "project_work_id"
  User ||--o{ RestRequest : "proposed_by_user_id"
  User |o--o{ RestRequest : "resolved_by_user_id"
  Worker ||--o{ SavingsMovement : "worker_id"
  Project |o--o{ SavingsMovement : "project_id"
  User ||--o{ SavingsMovement : "user_id"
  SavingsMovement |o--o{ SavingsMovement : "reverses_movement_id"
  SavingsMovement ||--o| SavingsMovement : "reversal"
  StockExit ||--o{ SiteDeliveryConfirmation : "stock_exit_id"
  SiteDeliveryConfirmation ||--o{ SiteDeliveryConfirmationItem : "items"
  User ||--o{ SiteDeliveryConfirmation : "confirmed_by"
  Concept |o--o{ SiteDeliveryConfirmationItem : "concept_id"
  ProjectWork ||--o{ StaffRequest : "project_work_id"
  User ||--o{ StaffRequest : "requested_by_user_id"
  StaffRequest ||--o{ StaffRequestLine : "staff_request_id"
  Worker ||--o{ StaffRequestLine : "worker_id"
  WorkerGroup |o--o{ StaffRequestLine : "worker_group_id"
  WorkerAssignment |o--o{ StaffRequestLine : "worker_assignment_id"
  User |o--o{ StaffRequestLine : "resolved_by_user_id"
  Worker ||--o{ StandingDeduction : "worker_id"
  User ||--o{ StandingDeduction : "created_by_user_id"
  StockEntry ||--o{ StockCertificate : "stock_entry_id"
  Concept ||--o{ StockCertificate : "concept_id"
  User ||--o{ StockCertificate : "uploaded_by"
  Concept |o--o{ StockEntry : "concept_id"
  Tool |o--o{ StockEntry : "tool_id"
  User ||--o{ StockEntry : "created_by"
  StockEntry ||--o| StockExit : "returnedExit"
  StockEntry ||--o{ StockEntryItem : "stock_entry_id"
  Concept ||--o{ StockEntryItem : "concept_id"
  Concept |o--o{ StockExit : "concept_id"
  Tool |o--o{ StockExit : "tool_id"
  Worker |o--o{ StockExit : "recipient_worker_id"
  Project |o--o{ StockExit : "project_id"
  ProjectWork |o--o{ StockExit : "project_work_id"
  StockEntry |o--o{ StockExit : "return_stock_entry_id"
  StockExit ||--o| SiteDeliveryConfirmation : "siteDeliveryConfirmation"
  User ||--o{ StockExit : "created_by"
  StockExit ||--o{ StockExitItem : "stock_exit_id"
  Concept ||--o{ StockExitItem : "concept_id"
  Supplier ||--o| SupplierContact : "primaryContact"
  User |o--o{ Supplier : "portal_user_id"
  User |o--o{ Supplier : "portal_access_managed_by"
  Supplier ||--o{ SupplierContact : "supplier_id"
  Supplier ||--o{ SupplierLocation : "supplier_id"
  ToolCategory ||--o{ Tool : "tool_category_id"
  Tool ||--o{ ToolCalibration : "tool_id"
  ToolCategory |o--o{ ToolCategory : "parent_id"
  Tool ||--o{ ToolControl : "tool_id"
  ProjectWork ||--o{ ToolControl : "project_work_id"
  ConceptCategory }o--o{ User : "conceptCategories"
  User ||--o| Supplier : "supplier"
  ProjectWork }o--o{ User : "captureProjectWorks"
  ProjectWork |o--o{ Worker : "project_work_id"
  PositionCategory |o--o{ Worker : "position_category_id"
  Worker ||--o| WorkerFile : "file"
  User |o--o{ Worker : "field_registered_by_user_id"
  ProjectWork |o--o{ Worker : "field_project_work_id"
  Worker |o--o{ Worker : "merged_into_worker_id"
  Worker ||--o| WorkerAssignment : "currentAssignment"
  Worker ||--o| WorkerPayoutMethod : "latestPayoutMethod"
  Worker }o--o{ WorkerGroup : "groups"
  Worker ||--o{ WorkerAssignment : "worker_id"
  WorkerAssignment ||--o| WorkerReleaseRequest : "pendingReleaseRequest"
  ProjectWork ||--o{ WorkerAssignment : "project_work_id"
  WorkerGroup |o--o{ WorkerAssignment : "worker_group_id"
  User |o--o{ WorkerAssignment : "approved_by_user_id"
  WorkerAssignment |o--o{ WorkerAssignment : "replaced_assignment_id"
  Worker ||--o{ WorkerAttendance : "worker_id"
  WorkerGroup |o--o{ WorkerAttendance : "worker_group_id"
  ProjectWork |o--o{ WorkerAttendance : "project_work_id"
  User |o--o{ WorkerAttendance : "captured_by_user_id"
  User |o--o{ WorkerAttendance : "changed_by_user_id"
  User |o--o{ WorkerAttendance : "voided_by_user_id"
  Worker ||--o{ WorkerDc3 : "worker_id"
  Worker ||--o{ WorkerFile : "worker_id"
  ProjectWork |o--o{ WorkerGroup : "project_work_id"
  Worker }o--o{ WorkerGroup : "members"
  Worker }o--o{ WorkerGroup : "activeMembers"
  Worker ||--o{ WorkerLoan : "worker_id"
  Worker |o--o{ WorkerLoan : "payee_worker_id"
  Payee |o--o{ WorkerLoan : "payee_id"
  WorkerLoan ||--o{ WorkerLoanMovement : "worker_loan_id"
  Project |o--o{ WorkerLoanMovement : "project_id"
  User ||--o{ WorkerLoanMovement : "user_id"
  WorkerLoanMovement ||--o| WorkerLoanMovement : "reversal"
  Worker ||--o{ WorkerOvertime : "worker_id"
  ProjectWork ||--o{ WorkerOvertime : "project_work_id"
  ProjectWork ||--o{ WorkerOvertime : "charge_project_work_id"
  User ||--o{ WorkerOvertime : "captured_by_user_id"
  Worker ||--o{ WorkerPayoutMethod : "worker_id"
  Worker |o--o{ WorkerPayoutMethod : "payee_worker_id"
  Payee |o--o{ WorkerPayoutMethod : "payee_id"
  User ||--o{ WorkerPayoutMethod : "set_by_user_id"
  Worker ||--o{ WorkerReleaseRequest : "worker_id"
  WorkerAssignment ||--o{ WorkerReleaseRequest : "worker_assignment_id"
  ProjectWork ||--o{ WorkerReleaseRequest : "project_work_id"
  User ||--o{ WorkerReleaseRequest : "requested_by_user_id"
  User |o--o{ WorkerReleaseRequest : "resolved_by_user_id"
  Worker ||--o{ WorkerSalary : "worker_id"
  Worker ||--o{ WorkerSupport : "worker_id"
  ProjectWork ||--o{ WorkerSupport : "from_project_work_id"
  ProjectWork ||--o{ WorkerSupport : "to_project_work_id"
  User ||--o{ WorkerSupport : "set_by_user_id"
  Worker ||--o{ WorkerTermination : "worker_id"
  ProjectWork |o--o{ WorkerTermination : "project_work_id"
  PositionCategory |o--o{ WorkerTermination : "position_category_id"
  Worker ||--o{ WorkerVacation : "worker_id"
  User |o--o{ WorkerVacation : "requested_by_user_id"
  User |o--o{ WorkerVacation : "resolved_by_user_id"
```

## Módulos

| Módulo | Área | Estado | Modelos | Depende de | Audita | Archivos | Specs |
|---|---|---|---|---|---|---|---|
| Familias | Configuración | Implementado | ConceptCategory, ConceptSubcategory | Usuarios | no | — | — |
| Conceptos | Configuración | Implementado | Concept, SiteDeliveryConfirmationItem | Familias | no | — | HR-005 |
| Seguimiento de eventos | Compras | Implementado | PurchaseOrderMilestone, PurchaseOrderMilestoneCredit | Alta de facturas, Mis Órdenes de Compra, Usuarios | no | — | — |
| Evidences | Sin área | Implementado | PurchaseOrderEvidence | Seguimiento de eventos, Contado, Mis Órdenes de Compra, Usuarios | sí | — | — |
| Revisión de incidencias | Recursos Humanos | Implementado | AttendanceAlertReview, AttendanceBulkCapture, AttendanceCorrection, AttendanceDayRelease, AttendanceUnlock, FieldAuditItem, Incentive, LateOvertimeRequest, OvertimeDayRelease, Payee, PayrollAdjustment, PayrollAdjustmentCompensation, PayrollEntry, PayrollPeriod, PayrollProject, PayrollSetting, PayrollWorkerDeduction, PositionCategory, RestRequest, SavingsMovement, StaffRequest, StaffRequestLine, StandingDeduction, Worker, WorkerAssignment, WorkerAttendance, WorkerDc3, WorkerFile, WorkerGroup, WorkerLoan, WorkerLoanMovement, WorkerOvertime, WorkerPayoutMethod, WorkerReleaseRequest, WorkerSalary, WorkerSupport, WorkerTermination, WorkerVacation | Project Works, Proyectos, Usuarios | sí | s3 | HR-016, HR-018, HR-019, HR-020, HR-021, HR-022, HR-023, HR-024, HR-025, HR-026, HR-027, HR-028, HR-029, HR-030, HR-031, HR-032, HR-033, HR-034, HR-035, HR-036, HR-037, HR-038, HR-039, HR-040, HR-041, HR-042, HR-043, HR-044, HR-045, HR-046, HR-047, HR-048, HR-049 |
| Contado | Compras | Implementado | PurchaseOrderInvoice | Seguimiento de eventos, Mis Órdenes de Compra | sí | — | — |
| Maintenance Logs | Sin área | Implementado | MaintenanceLog | Bienes Móviles | no | s3 | — |
| SOLMATs | Almacén | Implementado | MaterialRequest, MaterialRequestChangeNote, MaterialRequestItem, MaterialRequestItemProjectWork | Familias, Conceptos, Project Works, Proyectos, SOLCOMs, Usuarios | no | s3 | — |
| Vales de Material | Almacén | Implementado | MaterialVoucher, MaterialVoucherItem | Project Works, Proyectos, Proveedores, Usuarios | sí | — | — |
| Bienes Móviles | Portal Proveedor | Implementado | MobileAsset, MobileAssetDocument | — | sí | s3 | — |
| Notificaciones | Configuración | Implementado | Notification, NotificationRecipient | Usuarios | no | — | — |
| Alta de facturas | Compras | Implementado | Payment | Seguimiento de eventos, Contado | sí | s3 | HR-015, HR-007, HR-008, HR-012 |
| Project Works | Sin área | Implementado | ProjectWork | Proyectos, Usuarios | sí | — | HR-017 |
| Proyectos | Portal Proveedor | Implementado | Project, ProjectAgreement, ProjectDocument, ProjectEstimate, ProjectEstimateFile, ProjectEstimateInvoice | Project Works, Usuarios | sí | s3 | HR-004, HR-003 |
| Buscar OCs | Almacén | Implementado | PurchaseOrderChangeRequest, PurchaseOrderMilestoneFulfillment | Seguimiento de eventos, Evidences, Mis Órdenes de Compra, Usuarios | sí | — | HR-002 |
| SOLCOMs | Compras | Implementado | PurchaseRequest, PurchaseRequestChangeNote, PurchaseRequestItem | Conceptos, SOLMATs, Project Works, Proyectos, Usuarios | no | s3 | — |
| Entregas en obra | Portal Proveedor | Implementado | SiteDeliveryConfirmation, StockExit, StockExitItem | Conceptos, Revisión de incidencias, Project Works, Proyectos, Consulta, Registro, Usuarios | sí | — | — |
| Consulta | Inventario | Implementado | StockEntry, StockEntryItem | Conceptos, Registro, Usuarios | sí | s3 | HR-009 |
| Supplier Contacts | Sin área | Implementado | SupplierContact | Proveedores | sí | — | — |
| Supplier Locations | Sin área | Implementado | SupplierLocation | Proveedores | sí | s3 | — |
| Mis Órdenes de Compra | Portal Proveedor | Implementado | PurchaseOrder, PurchaseOrderAnnex, PurchaseOrderItem, PurchaseOrderItemDelivery | Conceptos, Seguimiento de eventos, Evidences, Bienes Móviles, Project Works, Proyectos, SOLCOMs, Proveedores, Usuarios | no | — | HR-013 |
| Proveedores | Portal Proveedor | Implementado | Supplier | Usuarios | sí | s3 | HR-001 |
| Tool Calibrations | Sin área | Implementado | ToolCalibration | Registro | no | s3 | — |
| Categorias | Portal Proveedor | Implementado | ToolCategory | — | no | — | — |
| Control de uso | Portal Proveedor | Implementado | ToolControl | Project Works, Registro | sí | — | — |
| Registro | Portal Proveedor | Implementado | Tool | Categorias | sí | s3 | — |
| Usuarios | Configuración | Implementado | User | — | no | — | — |

## Servicios transversales

- **Auditoría:** `App\Services\NotificationService` en PurchaseOrderController, SupplierController, SupplierContactController, SupplierLocationController, MobileAssetController, ProjectController, ProjectWorkController, ProjectEstimateController, ProjectAgreementController, ProjectEstimateInvoiceController, ProjectEstimateFileController, AttendanceAlertReviewController, PayrollSettingController, StandingDeductionController, WorkerLoanController, WorkerPayoutMethodController, WorkerController, WorkerFileController, WorkerDc3Controller, WorkerTerminationController, WorkerGroupController, WorkerVacationController, PositionCategoryController, PayrollProjectController, PayrollPeriodController, ToolControlController, ToolController, SiteDeliveryController, PurchaseOrderMilestoneController, PaymentController, PurchaseOrderChangeRequestController, PurchaseOrderInvoiceController, PurchaseOrderEvidenceController, PurchaseOrderMilestoneFulfillmentController, StockController, StockEntryController, StockExitController, MaterialVoucherController.
- **Archivos:** `s3` (PurchaseRequestController, MaterialRequestController, SupplierController, SupplierLocationController, MobileAssetController, MaintenanceLogController, ProjectController, ProjectEstimateController, ProjectAgreementController, ProjectEstimateInvoiceController, ProjectEstimateFileController, WorkerController, WorkerFileController, WorkerDc3Controller, ToolController, ToolCalibrationController, PurchaseOrderMilestoneController, PaymentController, StockEntryController). Disco por defecto: `local`.
- **Roles y permisos:** User · autenticación con Fortify.

## Advertencias

- **Notification::user:** Relación sin return type. Agrega `: BelongsTo` para que se detecte por tipo.
- **Supplier::purchaseOrders:** Relación sin return type. Agrega `: HasMany` para que se detecte por tipo.
- **Supplier::materialVouchers:** Relación sin return type. Agrega `: HasMany` para que se detecte por tipo.
- **Supplier::contacts:** Relación sin return type. Agrega `: HasMany` para que se detecte por tipo.
- **Supplier::primaryContact:** Relación sin return type. Agrega `: HasOne` para que se detecte por tipo.
- **Supplier::locations:** Relación sin return type. Agrega `: HasMany` para que se detecte por tipo.
- **SupplierContact::supplier:** Relación sin return type. Agrega `: BelongsTo` para que se detecte por tipo.
- **SupplierLocation::supplier:** Relación sin return type. Agrega `: BelongsTo` para que se detecte por tipo.
- **PurchaseOrderMilestoneAdjustment:** No se pudo asignar a un módulo: solo tiene padres compartidos (User). Decláralo en `architecture.modules.*.models` de docs/specs/_project.json.
- **StockCertificate:** No se pudo asignar a un módulo: padres en módulos distintos: concepts (Concept), stocks (StockEntry). Marca los catálogos en `architecture.shared` o declara el modelo en `architecture.modules.*.models` de _project.json.
- **UserInfo:** No se pudo asignar a un módulo: no tiene relaciones belongsTo. Decláralo en `architecture.modules.*.models` de docs/specs/_project.json.
- **WorkerGroupMember:** No se pudo asignar a un módulo: no tiene relaciones belongsTo. Decláralo en `architecture.modules.*.models` de docs/specs/_project.json.
- **WorkerSalaryRate:** No se pudo asignar a un módulo: no tiene relaciones belongsTo. Decláralo en `architecture.modules.*.models` de docs/specs/_project.json.

## Specs

| Spec | Tipo | Módulo | Estado |
|---|---|---|---|
| HR-001 | ext-action | Proveedores — Estado de cuenta de proveedores | implementado |
| HR-003 | new | Proyectos | implementado |
| HR-004 | ext-sub | Estimaciones — Repositorio de archivos de estimaciones | implementado |
| HR-005 | ext-rule | Suministros — Descripción de hasta 2500 caracteres en SOLMAT, SOLCOM y OC | implementado |
| HR-009 | ext-rule | Inventario — Editar y eliminar movimientos por Almacén | implementado |
| HR-010 | ext-rule | Ordenes de Compra — Descarga de PDF de OC por Almacén, Dirección y Pagos | implementado |
| HR-011 | ext-rule | Ordenes de Compra — Compras registra entregas y cumplimientos en sus OC | implementado |
| HR-014 | ext-rule | Ordenes de Compra — Impuesto cedular como retención en órdenes de compra | implementado |
| HR-015 | ext-rule | Pagos — Exportar pagos pendientes de autorización a Excel | implementado |
| HR-016 | ext-rule | Recursos Humanos — Roles de RH v6: RH ayudante, Revisor de nómina y quién ve montos | implementado |
| HR-017 | ext-fields | Obras — Obras para RH: Oficina y supervisores de captura | implementado |
| HR-018 | new | Recursos Humanos — Configuración de nómina | implementado |
| HR-019 | new | Recursos Humanos — Asignaciones de personal a Obra y Bandeja de personal | implementado |
| HR-020 | ext-fields | Recursos Humanos — Cuadrillas globales con historial | implementado |
| HR-021 | new | Recursos Humanos — Solicitud de personal y visto bueno de RH | implementado |
| HR-022 | new | Recursos Humanos — Salidas de Obra: "Ya no está en mi Obra" | implementado |
| HR-023 | ext-fields | Recursos Humanos — Incidencias diarias en asistencias | implementado |
| HR-024 | new | Recursos Humanos — Captura diaria por Obra, liberación del día, habilitación 24 h y apoyos | implementado |
| HR-025 | new | Recursos Humanos — Horas extra: captura del día anterior hasta las 10:00 | implementado |
| HR-026 | new | Recursos Humanos — HE fuera de plazo: solicitud por persona y aprobación de RH | implementado |
| HR-027 | new | Recursos Humanos — Descansos propuestos por Obra y aprobados por RH | implementado |
| HR-028 | ext-fields | Recursos Humanos — Vacaciones solicitadas desde Obra y aprobación en bloque | implementado |
| HR-029 | new | Recursos Humanos — Correcciones de días cerrados y capturas retroactivas | implementado |
| HR-030 | ext-fields | Recursos Humanos — Alta en obra con NSS y CURP, activación por RH y fusión de duplicados | implementado |
| HR-031 | ext-fields | Recursos Humanos — DC3 con vigencia y Mis trabajadores para Obra | aprobado |
| HR-032 | ext-rule | Recursos Humanos — Baja: cierra la asignación y cancela descansos y vacaciones posteriores | implementado |
| HR-033 | ext-action | Recursos Humanos — Captura general de RH y consulta por Obra | implementado |
| HR-034 | new | Recursos Humanos — Incongruencias diarias y controles semanales | aprobado |
| HR-035 | new | Recursos Humanos — Captura sin conexión desde el celular | borrador |
| HR-036 | new | Recursos Humanos — Forma de pago y beneficiarios | implementado |
| HR-037 | new | Recursos Humanos — Préstamos a trabajadores con abonos automáticos | implementado |
| HR-038 | new | Recursos Humanos — Descuentos fijos (pensión, Infonavit) y caja de ahorro | implementado |
| HR-039 | new | Recursos Humanos — Nómina por Proyecto: cálculo y revisión de incidencias del Revisor | implementado |
| HR-040 | ext-action | Recursos Humanos — Nómina de RH jefe: montos, descuentos, salario final y cierre del Proyecto | implementado |
| HR-041 | ext-fields | Recursos Humanos — Pago anticipado: pagar hasta un día del periodo | implementado |
| HR-042 | ext-sub | Recursos Humanos — Ajustes de nómina por cambios en periodos cerrados | implementado |
| HR-043 | ext-fields | Recursos Humanos — Autorización de dispersión por Dirección y Excel para el banco | implementado |
| HR-044 | public | Recursos Humanos — Por persona: nómina de un periodo persona por persona | implementado |
| HR-045 | public | Recursos Humanos — Costos de mano de obra por Gerente, Proyecto y Obra | implementado |
| HR-046 | public | Recursos Humanos — Reporte dinámico de altas y bajas | aprobado |
| HR-047 | public | Recursos Humanos — Bitácora de RH por rol | aprobado |
| HR-048 | public | Recursos Humanos — Verificación de integridad de nómina | implementado |
| HR-049 | ext-rule | Recursos Humanos — Retiro del RH anterior que no aplica en RH v6 | implementado |

---

_Generado con Estoria Spec Tool · Estoria Studio_
