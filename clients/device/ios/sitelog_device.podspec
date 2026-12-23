#
# To learn more about a Podspec see http://guides.cocoapods.org/syntax/podspec.html.
# Run `pod lib lint sitelog_device.podspec` to validate before publishing.
#
Pod::Spec.new do |s|
  s.name             = 'sitelog_device'
  s.version          = '1.0.0'
  s.summary          = 'What GeckoX Site Log needs from the phone itself.'
  s.description      = <<-DESC
The key of the installation and saving a file.
                       DESC
  s.homepage         = 'https://geckox.net'
  s.license          = { :type => 'Proprietary' }
  s.author           = 'GeckoX'
  s.source           = { :path => '.' }
  s.source_files = 'sitelog_device/Sources/sitelog_device/**/*'
  s.dependency 'Flutter'
  s.platform = :ios, '15.0'

  # Flutter.framework does not contain a i386 slice.
  s.pod_target_xcconfig = { 'DEFINES_MODULE' => 'YES', 'EXCLUDED_ARCHS[sdk=iphonesimulator*]' => 'i386' }
  s.swift_version = '5.0'

end
