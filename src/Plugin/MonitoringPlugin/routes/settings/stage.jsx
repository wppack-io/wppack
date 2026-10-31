import MonitoringPage from '../../ui/MonitoringPage';
import SettingsPage from '../../ui/pages/SettingsPage';

export const stage = () => (
	<MonitoringPage current="/settings">
		<SettingsPage />
	</MonitoringPage>
);
