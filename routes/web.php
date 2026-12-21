<?php

use App\Http\Controllers\Agenda\ExportMonthController;
use App\Http\Controllers\Webhooks\DiagnosticWebhookController;
use App\Http\Controllers\Webhooks\WhatsappBotWebhookController;
use App\Http\Controllers\Webhooks\WhatsappWebhookController;
use App\Livewire\Activities\Index as ActivitiesIndex;
use App\Livewire\Agenda\Board as AgendaBoard;
use App\Livewire\Agenda\Book as AgendaBook;
use App\Livewire\Agenda\BookingLinks as AgendaBookingLinks;
use App\Livewire\Agenda\Calendars as AgendaCalendars;
use App\Livewire\Agenda\Events as AgendaEvents;
use App\Livewire\Agenda\Invitations as AgendaInvitations;
use App\Livewire\Agenda\Meetings as AgendaMeetings;
use App\Livewire\Agenda\MeetingShow as AgendaMeetingShow;
use App\Livewire\Agenda\RespondInvitation;
use App\Livewire\Auth\Login;
use App\Livewire\Dashboard;
use App\Livewire\Deals\Form as DealForm;
use App\Livewire\Deals\Kanban;
use App\Livewire\Deals\Show as DealShow;
use App\Livewire\Organizations\Form as OrganizationForm;
use App\Livewire\Organizations\Index as OrganizationsIndex;
use App\Livewire\Organizations\Show as OrganizationShow;
use App\Livewire\People\Form as PersonForm;
use App\Livewire\People\Index as PeopleIndex;
use App\Livewire\People\Show as PersonShow;
use App\Livewire\NeuroPass\Index as NeuroPassIndex;
use App\Livewire\Products\Index as ProductsIndex;
use App\Livewire\Profile;
use App\Livewire\Reports\Direction;
use App\Livewire\Settings\ApiTester as SettingsApiTester;
use App\Livewire\Settings\DesktopNotifications as SettingsDesktopNotifications;
use App\Livewire\Settings\Integrations;
use App\Livewire\Settings\WhatsappAccounts;
use App\Livewire\Settings\Users as SettingsUsers;
use App\Livewire\Whatsapp\Inbox as WhatsappInbox;
use App\Livewire\Sinergia\Hey as SinergiaHey;
use App\Livewire\Sinergia\HeyShow as SinergiaHeyShow;
use App\Livewire\Sinergia\ProjectShow as SinergiaProjectShow;
use App\Livewire\Sinergia\TaskShow as SinergiaTaskShow;
use App\Livewire\Sinergia\Tasks as SinergiaTasks;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::get('/login', Login::class)->name('login')->middleware('guest');

Route::post('/logout', function () {
    auth()->logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('login');
})->name('logout')->middleware('auth');

Route::post('/webhooks/diagnostico', DiagnosticWebhookController::class)->name('webhooks.diagnostico');
Route::get('/webhooks/whatsapp', [WhatsappWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [WhatsappWebhookController::class, 'receive'])->name('webhooks.whatsapp');
Route::post('/webhooks/whatsapp/bot', WhatsappBotWebhookController::class)->name('webhooks.whatsapp.bot');

Route::get('/reservar/{slug}', AgendaBook::class)->name('agenda.book');
Route::get('/invitacion/{token}', RespondInvitation::class)->name('agenda.invitation');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', Dashboard::class)->name('dashboard');

    Route::get('/agenda', AgendaBoard::class)->name('agenda.board');
    Route::get('/agenda/exportar', ExportMonthController::class)->name('agenda.export');
    Route::get('/agenda/eventos', AgendaEvents::class)->name('agenda.events');
    Route::get('/agenda/reuniones', AgendaMeetings::class)->name('agenda.meetings');
    Route::get('/agenda/reuniones/{meeting}', AgendaMeetingShow::class)->name('agenda.meetings.show');
    Route::get('/agenda/enlaces', AgendaBookingLinks::class)->name('agenda.links');
    Route::get('/agenda/invitaciones', AgendaInvitations::class)->name('agenda.invitations');

    Route::get('/sinergia', SinergiaTasks::class)->name('sinergia.tasks');
    Route::get('/sinergia/hey', SinergiaHey::class)->name('sinergia.hey');
    Route::get('/sinergia/hey/{conversation}', SinergiaHeyShow::class)->name('sinergia.hey.show');
    Route::get('/sinergia/proyectos/{project}', SinergiaProjectShow::class)->name('sinergia.projects.show');
    Route::get('/sinergia/tareas/{task}', SinergiaTaskShow::class)->name('sinergia.tasks.show');

    Route::get('/whatsapp', WhatsappInbox::class)->name('whatsapp.inbox');

    Route::get('/contactos', PeopleIndex::class)->name('contactos.index');
    Route::get('/contactos/{person}', PersonShow::class)->name('contactos.show');
    Route::get('/people', PeopleIndex::class)->name('people.index');
    Route::get('/people/create', PersonForm::class)->name('people.create');
    Route::get('/people/{person}/edit', PersonForm::class)->name('people.edit');
    Route::get('/people/{person}', PersonShow::class)->name('people.show');

    Route::get('/organizations', OrganizationsIndex::class)->name('organizations.index');
    Route::get('/organizations/create', OrganizationForm::class)->name('organizations.create');
    Route::get('/organizations/{organization}/edit', OrganizationForm::class)->name('organizations.edit');
    Route::get('/organizations/{organization}', OrganizationShow::class)->name('organizations.show');

    Route::get('/deals', Kanban::class)->name('deals.index');
    Route::get('/deals/create', DealForm::class)->name('deals.create');
    Route::get('/deals/{deal}', DealShow::class)->name('deals.show');

    Route::get('/productos', ProductsIndex::class)->name('products.index');
    Route::get('/neuropass', NeuroPassIndex::class)->name('neuropass.index');

    Route::get('/activities', ActivitiesIndex::class)->name('activities.index');
    Route::get('/reports', Direction::class)->name('reports.index');
    Route::get('/perfil', Profile::class)->name('profile.edit');
    Route::get('/settings/notificaciones', SettingsDesktopNotifications::class)->name('settings.notifications');
    Route::get('/settings/users', SettingsUsers::class)->name('settings.users');
    Route::get('/settings/calendarios', AgendaCalendars::class)->name('settings.calendars');
    Route::get('/settings/whatsapp', WhatsappAccounts::class)->name('settings.whatsapp');
    Route::get('/settings/integrations', Integrations::class)->name('settings.integrations');
    Route::get('/settings/api-tester', SettingsApiTester::class)->name('settings.api-tester');
});
