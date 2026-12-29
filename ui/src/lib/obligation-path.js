/**
 * The address of a visit's own charge.
 *
 * The API answers this read for `collection` as well as `finance`, but a grant made for
 * one branch is a grant for that branch: without the branch named the route answers 403
 * `branch_scope_required`, and a sheet that read that as "no obligation" told the desk a
 * visit owed nothing while the visit row said 300.
 *
 * @param {string} providerId the centre
 * @param {string} appointmentId the visit whose charge is being read
 * @param {string | null} [branchId] the visit's own branch, when it has one
 * @returns {string} the path the console asks for
 */
export function obligationPath(providerId, appointmentId, branchId = null) {
  const base = `providers/${providerId}/appointments/${appointmentId}/obligation`;

  return branchId === null || branchId === "" ? base : `${base}?branch_id=${encodeURIComponent(branchId)}`;
}
