import { createRouter, createWebHistory } from 'vue-router'
import LoginView from '@/views/auth/LoginView.vue'
import DashboardView from '@/views/admin/dashboard/DashboardView.vue'
import type { AppRoutes } from '@/types/router.ts'
import AuthLayout from '@/layouts/AuthLayout.vue'
import AdminLayout from '@/layouts/AdminLayout.vue'
import setupGuards from './guards.ts'
import UserListView from '@/views/admin/users/UserListView.vue'
import UnitListView from '@/views/admin/units/UnitListView.vue'
import WarehouseListView from '@/views/admin/Warehouses/WarehouseListView.vue'
import CategoryListView from '@/views/admin/Categories/CategoryListView.vue'
import ProductListView from '@/views/admin/Products/ProductListView.vue'
import CustomerListView from '@/views/admin/Customers/CustomerListView.vue'
import SupplierListView from '@/views/admin/Suppliers/SupplierListView.vue'
import WarehouseDocumentView from '@/views/admin/WarehouseDocuments/WarehouseDocumentView.vue'
import InventoryOpeningView from '@/views/admin/InventoryOpenings/InventoryOpeningView.vue'

const routes: AppRoutes = [
	{
		path: '/login',
		component: AuthLayout,
		meta: {
			guestOnly: true,
			title: 'Login',
		},
		children: [
			{
				path: '',
				name: 'login',
				component: LoginView,
			},
		],
	},
	{
		path: '/admin',
		component: AdminLayout,
		meta: {
			requiresAuth: true,
			title: 'Admin',
			breadcrumb: 'Kho hàng',
		},
		children: [
			{
				path: '',
				name: 'admin.dashboard',
				component: DashboardView,
				meta: {
					title: 'Dashboard',
					breadcrumb: 'Tổng quan',
				},
			},
			{
				path: 'users',
				name: 'admin.users',
				component: UserListView,
				meta: {
					title: 'Users',
					breadcrumb: 'Danh mục tài khoản',
				},
			},
			{
				path: 'units',
				name: 'admin.units',
				component: UnitListView,
				meta: {
					title: 'Units',
					breadcrumb: 'Danh mục Đơn vị',
				},
			},
			{
				path: 'warehouses',
				name: 'admin.warehouses',
				component: WarehouseListView,
				meta: {
					title: 'Warehouses',
					breadcrumb: 'Danh mục Kho',
				},
			},
			{
				path: 'categories',
				name: 'admin.categories',
				component: CategoryListView,
				meta: {
					title: 'Categories',
					breadcrumb: 'Danh mục loại phẩm',
				},
			},
			{
				path: 'products',
				name: 'admin.products',
				component: ProductListView,
				meta: {
					title: 'Products',
					breadcrumb: 'Danh mục sản phẩm',
				},
			},
			{
				path: 'customers',
				name: 'admin.customers',
				component: CustomerListView,
				meta: {
					title: 'Customers',
					breadcrumb: 'Danh mục khách hàng (nhận)',
				},
			},
			{
				path: 'suppliers',
				name: 'admin.suppliers',
				component: SupplierListView,
				meta: {
					title: 'Suppliers',
					breadcrumb: 'Danh mục khách hàng (nhập)',
				},
			},
			{
				path: 'inventory-openings',
				name: 'admin.inventory-openings',
				component: InventoryOpeningView,
				meta: {
					title: 'Inventory Openings',
					breadcrumb: 'Tồn đầu kỳ',
				},
			},
			{
				path: 'warehouse-documents',
				name: 'admin.warehouse_documents',
				component: WarehouseDocumentView,
				meta: {
					title: 'Warehouse Documents',
					breadcrumb: 'Chứng từ kho',
				},
			},
		],
	},
	{
		path: '/',
		redirect: '/login',
	},
]

const router = createRouter({
	history: createWebHistory(),
	routes,
})

setupGuards(router)

export default router
