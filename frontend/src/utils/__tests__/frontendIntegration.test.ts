import assert from 'node:assert/strict'
import test from 'node:test'
import { mapAuthMeResponse } from '../authSession.ts'
import { normalizeApiErrorData } from '../apiError.ts'
import { isConfirmationCancelled } from '../confirmation.ts'
import { warehouseDocumentActionPath } from '../warehouseDocumentActions.ts'

test('maps /auth/me membership into the frontend auth user', () => {
  assert.deepEqual(
    mapAuthMeResponse({
      user: { id: 7, name: 'Owner', email: 'owner@example.test' },
      active_business: {
        id: 12,
        code: 'SHOP-12',
        name: 'Shop 12',
        role: 'owner',
        is_owner: true,
        status: 'active',
      },
    }),
    {
      id: 7,
      name: 'Owner',
      email: 'owner@example.test',
      business_id: 12,
      business_name: 'Shop 12',
    },
  )
})

test('recognizes confirmation cancellation without treating it as an API error', () => {
  assert.equal(isConfirmationCancelled('cancel'), true)
  assert.equal(isConfirmationCancelled('close'), true)
  assert.equal(isConfirmationCancelled(new Error('failed')), false)
})

test('normalizes backend validation errors and indexed fields', () => {
  assert.deepEqual(normalizeApiErrorData({
    message: 'Validation failed',
    errors: { 'details[0].quantity': ['Quantity is required'] },
  }, 422, 'Fallback'), {
    status: 422,
    message: 'Validation failed',
    fieldErrors: { 'details.0.quantity': ['Quantity is required'] },
  })
})

test('routes warehouse document confirm and cancel actions to backend endpoints', () => {
  assert.equal(warehouseDocumentActionPath(41, 'confirm'), 'warehouse-documents/41/confirm')
  assert.equal(warehouseDocumentActionPath(41, 'cancel'), 'warehouse-documents/41/cancel')
})
