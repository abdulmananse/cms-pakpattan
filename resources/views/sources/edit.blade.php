<x-admin-layout>
    <!-- [ Main Content ] start -->
    <div class="pcoded-main-container">
        <div class="pcoded-wrapper">
            <div class="pcoded-content">
                <div class="pcoded-inner-content">
                    
                    <!-- [ breadcrumb ] start -->
                    <x-breadcrumb title="Update Source" />
                    <!-- [ breadcrumb ] end -->
                    
                    <div class="main-body">
                        <div class="page-wrapper">
                            <!-- [ Main Content ] start -->
                            <div class="row">
                                <!-- [ basic-table ] start -->
                                <div class="col-xl-12">
                                    <div class="card card-custom gutter-b example example-compact">
                                        <!--begin::Form-->
                                        {{ html()->modelForm($source, 'PUT', route('sources.update', $source->uuid))->id('formValidation')->open() }}
                                            <div class="card-body row">
                                                @include ('sources.form')
                                            </div>
                                            <div class="card-footer">
                                                <button type="submit" class="btn btn-primary mr-2">Submit</button>
                                                <button type="button" onclick="window.location='{{ URL::previous() }}'" class="btn btn-secondary">Cancel</button>
                                            </div>
                                        {{ html()->form()->close() }}
                                    </div>
                                </div>
                                <!-- [ basic-table ] end -->
                            </div>
                            <!-- [ Main Content ] end -->
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- [ Main Content ] end -->


    @push('scripts')    
    <script src="{{ asset('js/jquery.validate.min.js') }}"></script>
    <script type="text/javascript">
        $('document').ready(function () {
            $('#formValidation').validate({
                ignore: ':hidden:not(.select2-supervisor)'
            });

            if ($.fn.select2 && $('.select2-supervisor').length) {
                $('.select2-supervisor').select2({
                    placeholder: '-- Select Primary Supervisor --',
                    allowClear: true,
                    width: '100%'
                });
            }

            function syncSupervisorRequirement() {
                var enabled = $('#requires_verification').is(':checked');
                $('#primary_supervisor_id').prop('required', enabled);
                $('#supervisor_required_star').toggleClass('d-none', !enabled);
            }

            $('#requires_verification').on('change', syncSupervisorRequirement);
            syncSupervisorRequirement();
        });
    </script>
    @endpush

</x-admin-layout>