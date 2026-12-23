/** Which staff roles may open each part of the workspace. The API checks them again. */
export const roles = {
  booking: ['owner', 'branch_manager', 'rental_agent', 'accountant', 'support'],
  rental: ['owner', 'branch_manager', 'rental_agent'],
  payment: ['owner', 'branch_manager', 'rental_agent', 'accountant'],
  finance: ['owner', 'accountant'],
  expenses: ['owner', 'accountant', 'branch_manager'],
  fleet: ['owner', 'branch_manager', 'fleet_manager'],
  media: ['owner', 'branch_manager', 'fleet_manager', 'content_manager'],
  calendar: ['owner', 'branch_manager', 'fleet_manager', 'rental_agent', 'sales_agent'],
  sales: ['owner', 'branch_manager', 'sales_agent', 'accountant'],
  customers: ['owner', 'branch_manager', 'rental_agent', 'support'],
  site: ['owner', 'content_manager'],
  owner: ['owner'],
  support: ['owner', 'branch_manager', 'support'],
}
