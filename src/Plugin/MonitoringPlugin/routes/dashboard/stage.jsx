import MonitoringPage from '../../ui/MonitoringPage';
import DashboardPage from '../../ui/pages/DashboardPage';

export const stage = () => (
	<MonitoringPage current="/">
		<DashboardPage />
	</MonitoringPage>
);
