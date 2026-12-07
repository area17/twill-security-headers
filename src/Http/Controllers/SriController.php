<?php

namespace A17\TwillSecurityHeaders\Http\Controllers;

use A17\Twill\Http\Controllers\Admin\ModuleController;
use A17\Twill\Models\Contracts\TwillModelContract;
use A17\Twill\Repositories\ModuleRepository;
use A17\Twill\Services\Forms\Fields\Input;
use A17\Twill\Services\Forms\Fields\Select;
use A17\Twill\Services\Forms\Fieldset;
use A17\Twill\Services\Forms\Form;
use A17\Twill\Services\Listings\Columns\Text;
use A17\Twill\Services\Listings\TableColumns;
use A17\TwillSecurityHeaders\Http\Requests\SriAssetRequest;
use A17\TwillSecurityHeaders\Models\SriAsset;
use A17\TwillSecurityHeaders\Repositories\SriAssetRepository;
use A17\TwillSecurityHeaders\Support\Permissions;

class SriController extends ModuleController
{
    protected $moduleName = 'sri';

    protected $modelName = 'SriAsset';

    protected $titleColumnKey = 'alias';

    protected $titleFormLabel = 'Alias';

    protected $defaultOrders = ['created_at' => 'desc'];

    protected function setUpController(): void
    {
        $this->disablePermalink();

        if (Permissions::gated()) {
            $this->middleware('can:' . Permissions::ability());
        }
    }

    public function getForm(TwillModelContract $model): Form
    {
        $form = parent::getForm($model);

        $isCreating = blank($model->getKey());

        $form->addFieldset(
            Fieldset::make()
                ->title('Asset')
                ->fields([
                    Input::make()
                        ->name('alias')
                        ->label('Alias')
                        ->note('Lowercase letters, digits and dashes. Cannot be changed after creation.')
                        ->disabled(!$isCreating),
                    Select::make()
                        ->name('kind')
                        ->label('Kind')
                        ->options([
                            ['value' => SriAsset::KIND_SCRIPT, 'label' => 'Script'],
                            ['value' => SriAsset::KIND_STYLE, 'label' => 'Stylesheet'],
                        ])
                        ->default(SriAsset::KIND_SCRIPT),
                    Input::make()
                        ->name('upstream_url')
                        ->label('Upstream URL')
                        ->note('Must start with https://'),
                ]),
        );

        $form->addFieldset(
            Fieldset::make()
                ->title('Monitoring')
                ->fields([
                    Input::make()
                        ->name('poll_interval_minutes')
                        ->label('Poll interval (minutes)')
                        ->type('number')
                        ->min(1)
                        ->note('Leave blank to use the package default. Recommend 5–10 for GTM.'),
                    Input::make()
                        ->name('max_bytes')
                        ->label('Max bytes')
                        ->type('number')
                        ->min(1024)
                        ->note('Leave blank to use the package default. Raise for large GTM containers.'),
                ]),
        );

        return $form;
    }

    protected function additionalIndexTableColumns(): TableColumns
    {
        $table = parent::additionalIndexTableColumns();

        $table->add(
            Text::make()
                ->field('kind')
                ->title('Kind'),
        );
        $table->add(
            Text::make()
                ->field('status')
                ->title('Status'),
        );
        $table->add(
            Text::make()
                ->field('upstream_url')
                ->title('Upstream URL'),
        );
        $table->add(
            Text::make()
                ->field('last_changed_at')
                ->title('Last changed')
                ->sortable(),
        );
        $table->add(
            Text::make()
                ->field('last_check_safe')
                ->title('Safety'),
        );
        $table->add(
            Text::make()
                ->field('last_check_message')
                ->title('Check message'),
        );
        $table->add(
            Text::make()
                ->field('last_checked_at')
                ->title('Last check')
                ->sortable(),
        );

        return $table;
    }

    protected function getRepository(): ModuleRepository
    {
        return app(SriAssetRepository::class);
    }

    public function getFormRequestClass(): string
    {
        return SriAssetRequest::class;
    }

    protected function getViewPrefix(): ?string
    {
        return 'twill-security-headers-sri::';
    }

    protected function getModelName(): string
    {
        return $this->modelName;
    }
}
