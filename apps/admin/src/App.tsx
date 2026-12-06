import { useMemo, type ReactNode } from "react";
import { Route, Routes } from "react-router-dom";
import { LocaleProvider, type LocaleSettings } from "@skygo/ui";
import { AppShell } from "@/components/AppShell";
import { RequireAuth, RequirePermission } from "@/components/guards";
import { useDisplaySettings } from "@/api/hooks";
import { TenantProvider } from "@/stores/tenant";
import ApprovalsPage from "@/pages/ApprovalsPage";
import AuditLogsPage from "@/pages/AuditLogsPage";
import CmsPage from "@/pages/CmsPage";
import DashboardPage from "@/pages/DashboardPage";
import InviteAcceptPage from "@/pages/InviteAcceptPage";
import LoginPage from "@/pages/LoginPage";
import RolesPage from "@/pages/RolesPage";
import SettingsPage from "@/pages/SettingsPage";
import TenancyPage from "@/pages/TenancyPage";
import UsersPage from "@/pages/UsersPage";
import AirlinesPage from "@/pages/masterdata/AirlinesPage";
import AirportsPage from "@/pages/masterdata/AirportsPage";
import CitiesPage from "@/pages/masterdata/CitiesPage";
import CountriesPage from "@/pages/masterdata/CountriesPage";
import CurrenciesPage from "@/pages/masterdata/CurrenciesPage";
import DestinationsPage from "@/pages/masterdata/DestinationsPage";
import ExchangeRatesPage from "@/pages/masterdata/ExchangeRatesPage";
import AircraftDetailPage from "@/pages/fleet/AircraftDetailPage";
import AircraftTypesPage from "@/pages/fleet/AircraftTypesPage";
import FleetPage from "@/pages/fleet/FleetPage";
import SeatMapDesignerPage from "@/pages/fleet/SeatMapDesignerPage";
import SeatMapsPage from "@/pages/fleet/SeatMapsPage";
import FlightDetailPage from "@/pages/network/FlightDetailPage";
import FlightsPage from "@/pages/network/FlightsPage";
import RoutesPage from "@/pages/network/RoutesPage";
import SchedulesPage from "@/pages/network/SchedulesPage";
import BookingClassesPage from "@/pages/network/BookingClassesPage";
import AncillariesPage from "@/pages/pricing/AncillariesPage";
import AncillaryRevenuePage from "@/pages/pricing/AncillaryRevenuePage";
import PaymentsPage from "@/pages/finance/PaymentsPage";
import PaymentExceptionsPage from "@/pages/finance/PaymentExceptionsPage";
import PrivacyRequestsPage from "@/pages/PrivacyRequestsPage";
import ReconciliationPage from "@/pages/finance/ReconciliationPage";
import ReportsPage from "@/pages/finance/ReportsPage";
import FraudPage from "@/pages/finance/FraudPage";
import NotificationTemplatesPage from "@/pages/finance/NotificationTemplatesPage";
import BookingsPage from "@/pages/bookings/BookingsPage";
import BookingDetailPage from "@/pages/bookings/BookingDetailPage";
import AlertsPage from "@/pages/ops/AlertsPage";
import CheckinPage from "@/pages/ops/CheckinPage";
import GatePage from "@/pages/ops/GatePage";
import DisruptionsPage from "@/pages/ops/DisruptionsPage";
import OpsBoardPage from "@/pages/ops/OpsBoardPage";
import DiscountsPage from "@/pages/pricing/DiscountsPage";
import FareFamiliesPage from "@/pages/pricing/FareFamiliesPage";
import FaresPage from "@/pages/pricing/FaresPage";
import PromoCodesPage from "@/pages/pricing/PromoCodesPage";
import TaxRulesPage from "@/pages/pricing/TaxRulesPage";

const DATE_STYLE_MAP: Record<string, LocaleSettings["dateStyle"]> = {
  "d/m/Y": "short", "d-m-Y": "short", "Y-m-d": "short", "m/d/Y": "short",
  "d M Y": "medium", "j M Y": "medium", "d.m.Y": "short",
  "F j, Y": "long", "j F Y": "long",
  "l, F j, Y": "full",
};

/** Feeds the API's display settings into the shared locale provider — every
 *  MoneyText/DateTimeText across pages then honours the company defaults. */
function LocaleBridge({ children }: { children: ReactNode }) {
  const { data } = useDisplaySettings();
  const settings = useMemo<Partial<LocaleSettings> | undefined>(
    () =>
      data
        ? {
            currency: data.currency,
            precision: data.currency_precision,
            timezone: data.timezone,
            dateStyle: DATE_STYLE_MAP[data.date_format] ?? "medium",
            locale: data.locale,
          }
        : undefined,
    [data],
  );
  return <LocaleProvider settings={settings}>{children}</LocaleProvider>;
}

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/invite/:token" element={<InviteAcceptPage />} />
      <Route
        element={
          <RequireAuth>
            <LocaleBridge>
              <TenantProvider>
                <AppShell />
              </TenantProvider>
            </LocaleBridge>
          </RequireAuth>
        }
      >
        <Route index element={<DashboardPage />} />
        <Route
          path="users"
          element={
            <RequirePermission permission="users.view">
              <UsersPage />
            </RequirePermission>
          }
        />
        <Route
          path="roles"
          element={
            <RequirePermission permission="roles.view">
              <RolesPage />
            </RequirePermission>
          }
        />
        <Route
          path="tenancy"
          element={
            <RequirePermission permission="companies.view">
              <TenancyPage />
            </RequirePermission>
          }
        />
        <Route
          path="privacy-requests"
          element={
            <RequirePermission permission="users.view">
              <PrivacyRequestsPage />
            </RequirePermission>
          }
        />
        <Route
          path="approvals"
          element={
            <RequirePermission permission="approvals.view">
              <ApprovalsPage />
            </RequirePermission>
          }
        />
        <Route
          path="audit"
          element={
            <RequirePermission permission="audit.view">
              <AuditLogsPage />
            </RequirePermission>
          }
        />
        <Route
          path="settings"
          element={
            <RequirePermission permission="settings.view">
              <SettingsPage />
            </RequirePermission>
          }
        />
        <Route
          path="cms"
          element={
            <RequirePermission permission="cms.manage">
              <CmsPage />
            </RequirePermission>
          }
        />
        <Route
          path="master-data/countries"
          element={
            <RequirePermission permission="countries.manage">
              <CountriesPage />
            </RequirePermission>
          }
        />
        <Route
          path="master-data/currencies"
          element={
            <RequirePermission permission="currencies.manage">
              <CurrenciesPage />
            </RequirePermission>
          }
        />
        <Route
          path="master-data/exchange-rates"
          element={
            <RequirePermission permission="exchange_rates.manage">
              <ExchangeRatesPage />
            </RequirePermission>
          }
        />
        <Route
          path="master-data/cities"
          element={
            <RequirePermission permission="cities.manage">
              <CitiesPage />
            </RequirePermission>
          }
        />
        <Route
          path="master-data/airports"
          element={
            <RequirePermission permission="airports.manage">
              <AirportsPage />
            </RequirePermission>
          }
        />
        <Route
          path="master-data/airlines"
          element={
            <RequirePermission permission="airlines.manage">
              <AirlinesPage />
            </RequirePermission>
          }
        />
        <Route
          path="master-data/destinations"
          element={
            <RequirePermission permission="destinations.manage">
              <DestinationsPage />
            </RequirePermission>
          }
        />
        <Route
          path="fleet/aircraft"
          element={
            <RequirePermission permission="fleet.view">
              <FleetPage />
            </RequirePermission>
          }
        />
        <Route
          path="fleet/aircraft/:id"
          element={
            <RequirePermission permission="fleet.view">
              <AircraftDetailPage />
            </RequirePermission>
          }
        />
        <Route
          path="fleet/aircraft-types"
          element={
            <RequirePermission permission="fleet.manage">
              <AircraftTypesPage />
            </RequirePermission>
          }
        />
        <Route
          path="fleet/seat-maps"
          element={
            <RequirePermission permission="seatmaps.manage">
              <SeatMapsPage />
            </RequirePermission>
          }
        />
        <Route
          path="fleet/seat-maps/:id"
          element={
            <RequirePermission permission="seatmaps.manage">
              <SeatMapDesignerPage />
            </RequirePermission>
          }
        />
        <Route
          path="network/routes"
          element={
            <RequirePermission permission="routes.view">
              <RoutesPage />
            </RequirePermission>
          }
        />
        <Route
          path="network/schedules"
          element={
            <RequirePermission permission="schedules.manage">
              <SchedulesPage />
            </RequirePermission>
          }
        />
        <Route
          path="network/flights"
          element={
            <RequirePermission permission="opsboard.view">
              <FlightsPage />
            </RequirePermission>
          }
        />
        <Route
          path="network/booking-classes"
          element={
            <RequirePermission permission="inventory.view">
              <BookingClassesPage />
            </RequirePermission>
          }
        />
        <Route
          path="network/flights/:id"
          element={
            <RequirePermission permission="opsboard.view">
              <FlightDetailPage />
            </RequirePermission>
          }
        />
        <Route
          path="pricing/fare-families"
          element={
            <RequirePermission permission="fares.view">
              <FareFamiliesPage />
            </RequirePermission>
          }
        />
        <Route
          path="pricing/fares"
          element={
            <RequirePermission permission="fares.view">
              <FaresPage />
            </RequirePermission>
          }
        />
        <Route
          path="pricing/tax-rules"
          element={
            <RequirePermission permission="fares.view">
              <TaxRulesPage />
            </RequirePermission>
          }
        />
        <Route
          path="pricing/discounts"
          element={
            <RequirePermission permission="fares.view">
              <DiscountsPage />
            </RequirePermission>
          }
        />
        <Route
          path="pricing/promo-codes"
          element={
            <RequirePermission permission="fares.view">
              <PromoCodesPage />
            </RequirePermission>
          }
        />
        <Route
          path="pricing/ancillaries"
          element={
            <RequirePermission permission="ancillaries.view">
              <AncillariesPage />
            </RequirePermission>
          }
        />
        <Route
          path="pricing/ancillary-revenue"
          element={
            <RequirePermission permission="ancillaries.view">
              <AncillaryRevenuePage />
            </RequirePermission>
          }
        />
        <Route
          path="bookings"
          element={
            <RequirePermission permission="bookings.view">
              <BookingsPage />
            </RequirePermission>
          }
        />
        <Route
          path="bookings/:id"
          element={
            <RequirePermission permission="bookings.view">
              <BookingDetailPage />
            </RequirePermission>
          }
        />
        <Route
          path="ops/board"
          element={
            <RequirePermission permission="opsboard.view">
              <OpsBoardPage />
            </RequirePermission>
          }
        />
        <Route
          path="ops/disruptions"
          element={
            <RequirePermission permission="opsboard.view">
              <DisruptionsPage />
            </RequirePermission>
          }
        />
        <Route
          path="ops/alerts"
          element={
            <RequirePermission permission="opsboard.view">
              <AlertsPage />
            </RequirePermission>
          }
        />
        <Route
          path="ops/checkin"
          element={
            <RequirePermission permission="checkin.desk">
              <CheckinPage />
            </RequirePermission>
          }
        />
        <Route
          path="ops/gate"
          element={
            <RequirePermission permission="checkin.gate">
              <GatePage />
            </RequirePermission>
          }
        />
        <Route
          path="finance/payments"
          element={
            <RequirePermission permission="payments.view">
              <PaymentsPage />
            </RequirePermission>
          }
        />
        <Route
          path="finance/reconciliation"
          element={
            <RequirePermission permission="reconciliation.manage">
              <ReconciliationPage />
            </RequirePermission>
          }
        />
        <Route
          path="finance/reports"
          element={
            <RequirePermission permission="reports.view">
              <ReportsPage />
            </RequirePermission>
          }
        />
        <Route
          path="finance/fraud"
          element={
            <RequirePermission permission="payments.view">
              <FraudPage />
            </RequirePermission>
          }
        />
        <Route
          path="finance/exceptions"
          element={
            <RequirePermission permission="inventory.view">
              <PaymentExceptionsPage />
            </RequirePermission>
          }
        />
        <Route
          path="finance/templates"
          element={
            <RequirePermission permission="notifications.manage">
              <NotificationTemplatesPage />
            </RequirePermission>
          }
        />
      </Route>
    </Routes>
  );
}
